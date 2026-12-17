<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PpobPricingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pengaturan harga jual layanan digital secara massal (admin). */
class AdminPpobPriceController extends Controller
{
    public function __construct(private readonly PpobPricingService $service) {}

    public function aturan(): JsonResponse
    {
        return ApiResponse::success($this->service->aturan(), 'Aturan harga berhasil dimuat.');
    }

    public function pratinjau(Request $request): JsonResponse
    {
        return ApiResponse::success($this->service->hitung($this->kriteria($request), false), 'Pratinjau harga siap.');
    }

    public function terapkan(Request $request): JsonResponse
    {
        $d = $this->kriteria($request, true);

        return ApiResponse::success($this->service->hitung($d, true, $request->user(), (int) $d['expected_count']), 'Harga jual diperbarui.');
    }

    public function excelPratinjau(Request $request): JsonResponse
    {
        $d = $request->validate([
            'file'  => ['required', 'file', 'mimes:xlsx', 'max:2048'],
        ] + $this->aturanExcel(), ['file.required' => 'Pilih file Excel (.xlsx).', 'file.mimes' => 'Format file harus .xlsx.', 'file.max' => 'Ukuran file maksimal 2 MB.']);

        return ApiResponse::success($this->service->excelPratinjau($request->file('file'), $this->aturanDariBoolean($d)), 'Pratinjau Excel siap.');
    }

    public function excelTerapkan(Request $request): JsonResponse
    {
        $d = $request->validate([
            'token'          => ['required', 'string', 'size:40'],
            'expected_count' => ['required', 'integer', 'min:0'],
        ] + $this->aturanExcel());

        return ApiResponse::success(
            $this->service->excelTerapkan($d['token'], $this->aturanDariBoolean($d), $request->user(), (int) $d['expected_count']),
            'Data Excel diterapkan.'
        );
    }

    public function riwayat(Request $request): JsonResponse
    {
        return ApiResponse::success($this->service->riwayat((int) $request->query('page', 1)), 'Riwayat perubahan harga dimuat.');
    }

    public function kembalikan(Request $request, string $batch): JsonResponse
    {
        return ApiResponse::success($this->service->kembalikan($batch, $request->user()), 'Perubahan dikembalikan.');
    }

    /** @return array<string, mixed> */
    private function kriteria(Request $request, bool $terapkan = false): array
    {
        $r = [
            'mode'         => ['required', Rule::in(['aturan', 'naik_turun'])],
            'type'         => ['nullable', 'string', 'max:30'],
            'brand'        => ['nullable', 'string', 'max:100'],
            'q'            => ['nullable', 'string', 'max:100'],
            'status'       => ['nullable', Rule::in(['active', 'inactive', 'semua'])],
            'scope'        => ['nullable', Rule::in(['semua', 'perlu_perhatian'])],
            'arah'         => ['required_if:mode,naik_turun', Rule::in(['naik', 'turun'])],
            'satuan'       => ['required_if:mode,naik_turun', Rule::in(['rupiah', 'persen'])],
            'nilai'        => ['required_if:mode,naik_turun', 'numeric', 'gt:0', 'max:100000000'],
            'bulatkan'     => ['nullable', 'integer', 'min:0', 'max:10000'],
            'izinkan_rugi' => ['nullable', 'boolean'],
            'aturan'                    => ['nullable', 'array'],
            'aturan.fee_percent'        => ['required_with:aturan', 'numeric', 'min:0', 'max:10'],
            'aturan.tiers'              => ['required_with:aturan', 'array', 'min:1', 'max:10'],
            'aturan.tiers.*.min_base'   => ['required', 'integer', 'min:0', 'max:1000000000'],
            'aturan.tiers.*.flat'       => ['required', 'integer', 'min:0', 'max:10000000'],
            'aturan.tiers.*.percent'    => ['required', 'numeric', 'min:0', 'max:50'],
            'aturan.tiers.*.step'       => ['required', 'integer', 'min:0', 'max:100000'],
        ];

        if ($terapkan) {
            $r['expected_count'] = ['required', 'integer', 'min:0'];
        }

        return $request->validate($r, [
            'nilai.required_if' => 'Isi nilai kenaikan atau penurunan.',
            'nilai.gt'          => 'Nilai harus lebih dari 0.',
        ]);
    }

    /** @return array<string, mixed> */
    private function aturanExcel(): array
    {
        return [
            'harga'          => ['nullable', Rule::in(['tetap', 'perlu', 'aturan', 'dari_file'])],
            'perbarui_modal' => ['nullable', 'boolean'],
            'perbarui_status' => ['nullable', 'boolean'],
            'aturan'                    => ['nullable', 'array'],
            'aturan.fee_percent'        => ['required_with:aturan', 'numeric', 'min:0', 'max:10'],
            'aturan.tiers'              => ['required_with:aturan', 'array', 'min:1', 'max:10'],
            'aturan.tiers.*.min_base'   => ['required', 'integer', 'min:0', 'max:1000000000'],
            'aturan.tiers.*.flat'       => ['required', 'integer', 'min:0', 'max:10000000'],
            'aturan.tiers.*.percent'    => ['required', 'numeric', 'min:0', 'max:50'],
            'aturan.tiers.*.step'       => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * Unggahan multipart mengirim boolean sebagai teks; rapikan.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function aturanDariBoolean(array $d): array
    {
        foreach (['perbarui_modal', 'perbarui_status'] as $k) {
            if (array_key_exists($k, $d)) {
                $d[$k] = filter_var($d[$k], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $d;
    }
}
