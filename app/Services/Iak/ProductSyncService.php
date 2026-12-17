<?php

namespace App\Services\Iak;

use App\Models\PpobProduct;
use RuntimeException;

class ProductSyncService
{
    public function __construct(private PriceListService $priceList) {}

    /**
     * Menyinkronkan harga modal dan status. Harga jual (price) TIDAK disentuh:
     * produk baru belum dijual sampai admin mengatur margin.
     *
     * @return array<string, mixed>
     */
    public function sync(bool $dryRun = false): array
    {
        $response = $this->priceList->getAll();
        $rc = $response['data']['rc'] ?? null;

        if ($rc !== '00') {
            throw new RuntimeException('Gagal ambil daftar harga IAK: ' . ($response['data']['message'] ?? 'tidak diketahui'));
        }

        $items = collect($response['data']['pricelist'] ?? [])
            ->filter(fn ($item) => is_array($item) && isset($item['product_code']));

        $types = $items
            ->countBy(fn ($item) => strtolower(trim((string) ($item['product_type'] ?? ''))))
            ->sortDesc()
            ->all();

        $enabled = array_map('strtolower', (array) config('ppob.enabled_types', []));
        $startedAt = now();
        $created = $updated = $skipped = 0;

        foreach ($items as $item) {
            $type = strtolower(trim((string) ($item['product_type'] ?? '')));
            $base = (int) ($item['product_price'] ?? 0);

            if (($enabled !== [] && ! in_array($type, $enabled, true)) || $base <= 0) {
                $skipped++;

                continue;
            }

            if ($dryRun) {
                continue;
            }

            $status = strtolower(trim((string) ($item['status'] ?? ''))) === 'active' ? 'active' : 'inactive';
            $product = PpobProduct::query()->where('product_code', $item['product_code'])->first();

            if ($product) {
                $product->update([
                    'base_price' => $base,
                    'status' => $status,
                    'raw_response' => $item,
                    'category' => strtolower(trim((string) ($item['product_category'] ?? ''))) ?: null,
                    'icon_url' => (strlen((string) ($item['icon_url'] ?? '')) > 4) ? substr((string) $item['icon_url'], 0, 500) : null,
                    'synced_at' => now(),
                ]);
                $updated++;
            } else {
                PpobProduct::query()->create([
                    'product_code' => $item['product_code'],
                    'type' => $type,
                    'brand' => $item['product_description'] ?? null,
                    'name' => $item['product_nominal'] ?? $item['product_code'],
                    'description' => $item['product_details'] ?? null,
                    'base_price' => $base,
                    'price' => null,
                    'status' => $status,
                    'raw_response' => $item,
                    'category' => strtolower(trim((string) ($item['product_category'] ?? ''))) ?: null,
                    'icon_url' => (strlen((string) ($item['icon_url'] ?? '')) > 4) ? substr((string) $item['icon_url'], 0, 500) : null,
                    'synced_at' => now(),
                ]);
                $created++;
            }
        }

        $deactivated = 0;

        if (! $dryRun) {
            $deactivated = PpobProduct::query()
                ->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('synced_at')->orWhere('synced_at', '<', $startedAt))
                ->update(['status' => 'inactive']);
        }

        return [
            'total' => $items->count(),
            'types' => $types,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'deactivated' => $deactivated,
            'sample' => $items->take(2)->values()->all(),
        ];
    }
}