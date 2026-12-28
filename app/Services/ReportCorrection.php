<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Order;
use App\Models\StaffUser;
use App\Support\Audit;
use App\Support\ReportHtml;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits to a completed report made on the Edit Report page, where any text of
 * the report can be changed. The edited report becomes the PDF the client
 * downloads; the version the client had before is kept as an "earlier report
 * version" file, for Data At Ease only. The order stays Completed.
 */
class ReportCorrection
{
    public const MAX_REGION_BYTES = 1_000_000;

    public function __construct(private Reports $reports) {}

    /**
     * @param  array<string, mixed>  $regions  edited HTML by region (see ReportHtml::REGIONS)
     * @return bool false when nothing was changed
     */
    public function saveEdited(Order $order, array $regions, StaffUser $staff, string $reason): bool
    {
        abort_unless($order->status === 'completed', 404);
        foreach (ReportHtml::REGIONS as $key) {
            if (strlen((string) ($regions[$key] ?? '')) > self::MAX_REGION_BYTES) {
                throw ValidationException::withMessages(['regions' => 'The report is too long to save.']);
            }
        }
        $regions = ReportHtml::cleanRegions($regions);
        if (ReportHtml::text($regions['body']) === '') {
            throw ValidationException::withMessages(['regions' => 'The report cannot be empty.']);
        }
        if ($regions === $this->reports->editedSource($order)) {
            return false;
        }

        $before = $this->reports->currentFullPdf($order);
        $pdf = $this->reports->editedPdf($order, $regions);

        DB::transaction(function () use ($order, $regions, $staff, $reason, $before, $pdf) {
            Audit::withReason($reason, function () use ($order, $regions, $staff, $before, $pdf) {
                $stamp = now()->format('m-d-Y g-i A');
                if ($order->reportUploads()->exists()) {
                    // The PDF the client had becomes an earlier version.
                    $order->reportUploads()->update(['category' => 'report_version']);
                } else {
                    Document::storeContents($order, $before, "Employment Screening Report before edit ({$stamp}).pdf", 'application/pdf', 'report_version', $staff);
                }
                $upload = Document::storeContents($order, $pdf, "Employment Screening Report {$order->reference}.pdf", 'application/pdf', 'report_upload', $staff);
                Document::storeContents($order, json_encode(['pdf' => $upload->uuid, 'regions' => $regions], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    "Edited report text ({$stamp}).json", 'application/json', 'report_source', $staff);
            });
            Audit::event('report_edited', $order, [], $reason);
        });

        return true;
    }
}
