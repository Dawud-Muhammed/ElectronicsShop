<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Desk;
use App\Services\ShopRevisions;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        $this->actingAs(User::where('kind', 'owner')->firstOrFail());
    }

    private function saveDraft(array $overrides): int
    {
        $data = $overrides + ['base_version' => ShopRevisions::currentId()] + Desk::brand();
        $this->post('/desk/settings', $data)->assertRedirect('/desk/settings')->assertSessionHasNoErrors();

        return (int) DB::table('brand_versions')->max('id');
    }

    private function publish(int $version, bool $confirm = false)
    {
        return $this->post('/desk/settings/'.$version.'/publish', ['base_version' => ShopRevisions::currentId(), 'confirm_currency' => $confirm]);
    }

    public function test_pending_brand_settings_are_private_and_restoring_preserves_history(): void
    {
        $this->get('/desk/settings')->assertOk();
        $base = Desk::brand();
        $first = $this->saveDraft(['name' => 'Orbit Ltd', 'notice' => 'Opening Monday']);
        $this->assertSame($base, Desk::brand());
        $this->publish($first)->assertSessionHasNoErrors();
        $this->assertSame('Orbit Ltd', Desk::brand()['name']);
        $second = $this->saveDraft(['name' => 'Current name', 'notice' => 'Open now']);
        $this->publish($second)->assertSessionHasNoErrors();
        $this->assertSame('Current name', Desk::brand()['name']);
        $this->publish($first)->assertSessionHasNoErrors();
        $this->assertSame('Orbit Ltd', Desk::brand()['name']);
        $this->assertGreaterThan($second, ShopRevisions::currentId());
        $this->assertDatabaseCount('brand_versions', 3);
        $this->assertDatabaseHas('audit_entries', ['action' => 'brand.publish', 'reference' => (string) ShopRevisions::currentId()]);
    }

    public function test_stale_draft_and_browser_cannot_overwrite_changes(): void
    {
        $first = $this->saveDraft(['name' => 'First draft']);
        $second = $this->saveDraft(['name' => 'Second draft']);
        $this->publish($second)->assertSessionHasNoErrors();
        $this->publish($first)->assertSessionHasErrors('revision');
        $this->post('/desk/settings', ['base_version' => 0] + Desk::brand())->assertSessionHasErrors('revision');
        $this->assertSame('Second draft', Desk::brand()['name']);
    }

    public function test_unassigned_staff_cannot_read_or_publish_settings(): void
    {
        $first = $this->saveDraft(['name' => 'Owner only']);
        $this->actingAs(User::where('email', 'technician@electronics.test')->firstOrFail());
        $this->get('/desk/settings')->assertForbidden();
        $this->post('/desk/settings', ['base_version' => 0] + Desk::brand())->assertForbidden();
        $this->publish($first)->assertForbidden();
    }

    public function test_currency_switch_requires_confirmation_and_is_locked_when_trade_begins(): void
    {
        $first = $this->saveDraft(['country' => 'GB', 'currency' => 'GBP', 'timezone' => 'Europe/London', 'address_format' => 'Address, town and postcode']);
        $this->publish($first)->assertSessionHasErrors('currency');
        $this->publish($first, true)->assertSessionHasNoErrors();
        $this->assertSame('GBP', Desk::brand()['currency']);
        $this->assertSame('Europe/London', Desk::brand()['timezone']);
        $second = $this->saveDraft(['currency' => 'EUR']);
        DB::table('shifts')->insert(['branch_id' => DB::table('branches')->min('id'), 'user_id' => auth()->id(), 'opening' => 0]);
        $this->publish($second, true)->assertSessionHasErrors('currency');
        $this->assertSame('GBP', Desk::brand()['currency']);
    }

    public function test_validation_blocks_unreadable_or_unsafe_settings(): void
    {
        $this->post('/desk/settings', [
            'base_version' => 0, 'timezone' => 'invalid', 'accent' => '#000000', 'hold_minutes' => 5, 'social' => 'javascript:bad', 'slides' => [['slug' => 'bad/url', 'headline' => '', 'subtitle' => 'bad']],
        ] + Desk::brand())->assertSessionHasErrors(['timezone', 'accent', 'hold_minutes', 'social', 'slides.0.slug', 'slides.0.headline']);
        $this->assertDatabaseCount('brand_versions', 0);
    }

    public function test_removed_logo_remains_available_to_historical_revisions(): void
    {
        Storage::fake('public');
        $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $id = $this->saveDraft(['logo_upload' => UploadedFile::fake()->createWithContent('logo.png', $pixel)]);
        $this->publish($id)->assertSessionHasNoErrors();
        $logo = Desk::brand()['logo'];
        $this->assertStringStartsWith('/storage/brand/', $logo);
        $this->publish($this->saveDraft(['remove_logo' => true]))->assertSessionHasNoErrors();
        $this->assertNull(Desk::brand()['logo']);
        Storage::disk('public')->assertExists(substr($logo, 9));
        $this->publish($id)->assertSessionHasNoErrors();
        $this->assertSame($logo, Desk::brand()['logo']);
    }
}
