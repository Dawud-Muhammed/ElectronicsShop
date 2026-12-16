<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class StoreMetadata
{
    public function forPage(string $view, ?object $product, Collection $stores): array
    {
        $brand = Desk::brand();
        $url = request()->url();
        $heading = $product?->name ?? match ($view) {
            'home' => $brand['seo_title'],
            'support' => 'Warranty and repairs',
            'new' => 'New arrivals',
            'collection' => 'Shop all electronics',
            default => ucfirst($view)
        };
        $private = in_array($view, ['bag', 'wishlist', 'compare']) || request()->has('q');
        $image = $product?->image ?? $brand['logo'] ?? $brand['icon'] ?? '/mark.svg';
        $schema = [
            '@context' => 'https://schema.org', '@type' => 'ElectronicsStore', 'name' => $brand['name'],
            'url' => url('/'), 'description' => $brand['about'],
            'department' => $stores->map(fn ($store) => [
                '@type' => 'ElectronicsStore', 'name' => $brand['name'].' · '.$store->name,
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => $store->address, 'addressCountry' => $brand['country']],
                'telephone' => $store->phone,
            ])->all(),
        ];
        if ($product) {
            $schema = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product->name,
                'description' => $product->description, 'image' => url($image), 'url' => $url,
                'model' => $product->attributes['Model'] ?? $product->slug,
                'offers' => $product->variants->map(fn ($variant) => [
                    '@type' => 'Offer', 'name' => $variant->size, 'sku' => $variant->sku, 'url' => $url.'?variant='.$variant->id,
                    'price' => number_format($variant->price / 100, 2, '.', ''), 'priceCurrency' => $brand['currency'],
                    'availability' => 'https://schema.org/'.($variant->stock->sum() > 0 ? 'InStock' : 'OutOfStock'),
                ])->all()];
            if ($product->brand) {
                $schema['brand'] = ['@type' => 'Brand', 'name' => $product->brand];
            }
        }

        return [
            'title' => $heading.' | '.$brand['name'], 'description' => Str::limit($product?->description ?: $brand['seo_description'], 180),
            'url' => $url, 'image' => url($image), 'private' => $private, 'schema' => $schema,
        ];
    }
}
