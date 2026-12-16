<?php

namespace App\Services;

use App\Http\Requests\BrandDraft;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ShopRevisions
{
    private const BUSINESS = ['currency', 'country', 'address_format', 'timezone', 'tax_id', 'hold_minutes'];

    private const POLICIES = ['policies', 'pickup', 'delivery'];

    public static function currentId(): int
    {
        return (int) DB::table('brand_versions')->whereNotNull('published_at')
            ->orderByDesc('published_at')->orderByDesc('id')->value('id');
    }

    public static function trading(): bool
    {
        return DB::table('orders')->exists() || DB::table('shifts')->exists();
    }

    private static function checkVersion(int $base): void
    {
        DB::select('SELECT pg_advisory_xact_lock(9810271)');
        if ($base !== self::currentId()) {
            throw ValidationException::withMessages(['revision' => 'A newer revision went live. Reload settings and review your changes before continuing.']);
        }
    }

    private static function guard(array $data, bool $publishing, bool $confirmed = false): void
    {
        $live = Desk::brand();
        if (Arr::only($live, self::POLICIES) != Arr::only($data, self::POLICIES)) {
            Desk::check($publishing ? 'policies.publish' : 'policies.edit');
        }
        if (Arr::only($live, self::BUSINESS) != Arr::only($data, self::BUSINESS)) {
            Desk::check('business.edit');
        }
        if ($data['currency'] !== $live['currency']) {
            if (self::trading()) {
                throw ValidationException::withMessages(['currency' => 'Orders or cash shifts already exist. This installation must keep its original currency to protect transaction history.']);
            }
            if ($publishing && ! $confirmed) {
                throw ValidationException::withMessages(['currency' => 'Check all product prices, stock costs, delivery fees and payment destinations before confirming a currency change.']);
            }
        }
    }

    public function draft(BrandDraft $request): int
    {
        $files = [];
        try {
            return DB::transaction(function () use ($request, &$files) {
                $base = $request->integer('base_version');
                self::checkVersion($base);
                $media = Desk::brand();
                if ($source = $request->integer('source')) {
                    $media = json_decode(DB::table('brand_versions')->where('id', $source)->value('data'), true, flags: JSON_THROW_ON_ERROR);
                }
                $data = Arr::except($request->validated(), ['base_version', 'reason', 'source', 'logo_upload', 'icon_upload', 'remove_logo', 'remove_icon']);
                $data['hold_minutes'] = (int) $data['hold_minutes'];
                self::guard($data, false);
                foreach (['logo', 'icon'] as $key) {
                    $data[$key] = $request->boolean('remove_'.$key) ? null : $media[$key];
                    if ($file = $request->file($key.'_upload')) {
                        $path = $file->store('brand', 'public');
                        abort_unless($path, 503, 'Upload could not be stored.');
                        $files[] = $path;
                        $data[$key] = '/storage/'.$path;
                    }
                }
                $id = DB::table('brand_versions')->insertGetId([
                    'user_id' => $request->user()->id, 'data' => json_encode($data, JSON_THROW_ON_ERROR),
                    'base_version' => $base, 'reason' => $request->validated('reason'), 'created_at' => now(),
                ]);
                Desk::audit('brand.draft', 'brand', $id, ['source' => $source ?: $base]);

                return $id;
            });
        } catch (Throwable $exception) {
            if ($files) {
                Storage::disk('public')->delete($files);
            }
            throw $exception;
        }
    }

    public function publish(int $id, int $author, int $base, bool $confirmed): void
    {
        DB::transaction(function () use ($id, $author, $base, $confirmed) {
            self::checkVersion($base);
            $row = DB::table('brand_versions')->where('id', $id)->first();
            abort_unless($row, 404);
            if ($row->published_at) {
                Desk::check('business.restore');
            } elseif ((int) $row->base_version !== $base) {
                throw ValidationException::withMessages(['revision' => 'This draft predates the published settings. Review it, check the differences and save a fresh draft.']);
            }
            $data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
            self::guard($data, true, $confirmed);
            if ($row->published_at) {
                $new = DB::table('brand_versions')->insertGetId([
                    'user_id' => $author, 'data' => $row->data, 'base_version' => $base, 'reason' => 'Restored revision #'.$id,
                    'created_at' => now(), 'published_at' => now(),
                ]);
            } else {
                DB::table('brand_versions')->where('id', $id)->update(['published_at' => now()]);
                $new = $id;
            }
            Desk::audit('brand.publish', 'brand', $new, ['previous' => $base, 'source' => $id]);
        });
    }
}
