<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeskOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    private function overview(User $user): array
    {
        $page = $this->actingAs($user)->get('/desk')->assertOk()->viewData('page');
        $this->assertSame('Overview', $page['component']);

        return $page['props']['cards'];
    }

    public function test_demo_staff_only_get_links_their_role_can_follow(): void
    {
        $this->actingAs(User::where('kind', 'customer')->firstOrFail())->get('/desk')->assertForbidden();
        foreach (User::whereIn('kind', ['owner', 'staff'])->get() as $user) {
            $cards = $this->overview($user);
            $this->assertNotEmpty($cards, $user->email);
            foreach ($cards as $card) {
                $this->get($card['href'])->assertOk();
            }
        }
    }

    public function test_dashboard_excludes_other_branches_and_unfinished_orders_and_respects_metric_grants(): void
    {
        $location = DB::table('branches')->where('code', 'BDR')->value('id');
        $other = DB::table('branches')->where('code', 'ADD')->value('id');
        foreach ([[$location, 'completed'], [$other, 'completed'], [$location, 'ready']] as $i => [$branch,$status]) {
            DB::table('orders')->insert(['branch_id' => $branch, 'number' => 'TEST-'.$i, 'kind' => 'retail', 'name' => 'Example',
                'status' => $status, 'paid' => 200, 'total' => 200, 'receipt_header' => '{}', 'created_at' => now(), 'completed_at' => $status === 'completed' ? now() : null]);
        }
        $this->withSession(['branch_id' => $location]);
        $props = $this->actingAs(User::whereEmail('manager@electronics.test')->firstOrFail())->get('/desk')->assertOk()->viewData('page')['props'];
        $this->assertCount(30, $props['sales']);
        $this->assertSame(200, array_sum(array_column($props['sales'], 'gross')));
        $this->assertSame(1, $props['sales'][29]['orders']);
        $this->assertNotNull($props['stock']);
        $props = $this->actingAs(User::whereEmail('technician@electronics.test')->firstOrFail())->get('/desk')->assertOk()->viewData('page')['props'];
        $this->assertNull($props['sales']);
        $this->assertNull($props['stock']);
        $this->assertContains('/desk/devices?open=1', array_column($props['cards'], 'href'));
    }

    public function test_customer_directory_contact_is_limited_to_linked_accounts_at_the_branch(): void
    {
        $customer = User::whereEmail('customer@electronics.test')->firstOrFail();
        $sales = User::whereEmail('sales@electronics.test')->firstOrFail();
        $url = '/desk/customers/'.$customer->id.'/contact';
        $this->actingAs($sales)->post($url, ['message' => 'Update'])->assertNotFound();
        $this->assertSame(0, $this->get('/desk/customers')->assertOk()->viewData('page')['props']['items']['total']);
        DB::table('orders')->insert([
            'branch_id' => DB::table('branches')->where('code', 'BDR')->value('id'),
            'number' => 'TEST', 'kind' => 'retail', 'name' => 'Example', 'user_id' => $customer->id,
            'total' => 200, 'receipt_header' => '{}', 'created_at' => now(),
        ]);
        $items = $this->get('/desk/customers?q=Abel')->assertOk()->viewData('page')['props']['items'];
        $this->assertSame('TEST', data_get($items, 'data.0.orders.0.number'));
        $this->post($url, ['message' => 'Update'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('notices', ['user_id' => $customer->id, 'body' => 'Update']);
        $this->assertDatabaseHas('audit_entries', ['action' => 'customer.contact', 'user_id' => $sales->id]);
    }
}
