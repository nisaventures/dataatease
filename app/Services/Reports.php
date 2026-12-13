<?php

namespace App\Services;

use App\Models\ApplicantEntry;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Services\Application\SectionSchema;
use App\Support\Audit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Employment Screening reports (Part 6).
 *  - Per-search PDF once the search is COMPLETED (RP-01); full report once the
 *    case is COMPLETED (RP-02). While reopened they are unavailable (RP-04) and
 *    are rebuilt from the latest data on every download.
 *  - A manually uploaded PDF replaces the automatic one for the client (RP-03).
 *  - Downloads are for signed-in users only and every download is logged (RP-06).
 *  - Client PDFs never contain staff names, turnaround or day counts (CP-16).
 */
class Reports
{
    public function searchAvailable(OrderSearch $search): bool
    {
        return $search->isCompleted();
    }

    public function fullAvailable(Order $order): bool
    {
        return $order->status === 'completed';
    }

    public function searchUpload(OrderSearch $search): ?Document
    {
        return $search->uploads()->first();
    }

    public function fullUpload(Order $order): ?Document
    {
        return $order->reportUploads()->first();
    }

    /** Download for a client: the uploaded PDF if there is one, otherwise the automatic report. */
    public function downloadSearch(OrderSearch $search, Model $by, bool $preferUpload = true): Response
    {
        abort_unless($this->searchAvailable($search), 404, 'This report is not available yet.');
        $name = $this->fileName($search->order, $search->product->name);
        Audit::event('report_downloaded', $search->order, ['type' => 'search', 'search' => $search->product->name, 'version' => $preferUpload && $this->searchUpload($search) ? 'uploaded' : 'automatic'], actor: $by);

        if ($preferUpload && ($upload = $this->searchUpload($search))) {
            return $this->stream($upload, $name);
        }

        return $this->pdf('reports.search', ['order' => $search->order, 'searches' => collect([$search]), 'title' => $search->product->name.' Report'])->download($name);
    }

    public function downloadFull(Order $order, Model $by, bool $preferUpload = true): Response
    {
        abort_unless($this->fullAvailable($order), 404, 'The full report is available once every search is completed.');
        $name = $this->fileName($order, 'Employment Screening Report');
        Audit::event('report_downloaded', $order, ['type' => 'full', 'version' => $preferUpload && $this->fullUpload($order) ? 'uploaded' : 'automatic'], actor: $by);

        if ($preferUpload && ($upload = $this->fullUpload($order))) {
            return $this->stream($upload, $name);
        }

        return $this->pdf('reports.full', [
            'order' => $order,
            'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Report',
            'rightsPages' => glob(resource_path('reports/fcra-summary-of-rights-*.png')) ?: [],
        ])->download($name);
    }

    /** Signed authorization: every consent the applicant accepted, with the exact text and signing details (RP-07). */
    public function downloadAuthorization(Order $order, Model $by): Response
    {
        abort_if($order->consents()->doesntExist(), 404);
        Audit::event('authorization_downloaded', $order, [], actor: $by);

        return $this->pdf('reports.authorization', [
            'order' => $order,
            'consents' => $order->consents()->with('version.document')->orderBy('signed_at')->get(),
            'release' => $order->documents()->where('category', 'signed_release')->first(),
            'title' => 'Signed Disclosure and Authorization',
        ])->download($this->fileName($order, 'Signed authorization'));
    }

    /** The authorization signed on screen by the applicant, as PDF bytes. */
    public function signedReleasePdf(Order $order, array $signing): string
    {
        return $this->pdf('reports.signed-release', [
            'order' => $order,
            'pages' => $order->authorizationPages(),
            'title' => 'Signed Disclosure and Authorization',
        ] + $signing)->output();
    }

    /**
     * Plain-language result for summaries: Clear, Record Found, Verified, ...
     * "flag" means the search needs review; "clear" means a good outcome.
     * In a verification a record found confirms the details, so it is the
     * record NOT found (or a discrepancy) that needs review.
     */
    public function outcome(OrderSearch $search): array
    {
        $verification = $search->product->isVerification();
        $finals = $search->results->where('state', 'final');
        $notFound = $verification && $finals->contains(fn ($r) => $r->record_found === false);
        $choice = $search->product->resultFields->first(fn ($f) => $f->type === 'select');
        if ($choice) {
            $values = $finals->map(fn ($r) => $r->data[$choice->key] ?? null)->filter()->unique()->values();
            if ($values->isNotEmpty()) {
                $bad = ($verification ? $notFound : (bool) $search->record_found) || $values->contains(fn ($v) => preg_match('/discrep|unable|positive|dilute/i', $v));

                return ['label' => $values->implode(' · '), 'flag' => $bad, 'clear' => ! $bad && ($verification || $search->record_found === false)];
            }
        }

        if ($verification) {
            return match (true) {
                $notFound => ['label' => 'Not Verified', 'flag' => true, 'clear' => false],
                $search->record_found === true => ['label' => 'Verified', 'flag' => false, 'clear' => true],
                default => ['label' => 'Completed', 'flag' => false, 'clear' => false],
            };
        }

        return match (true) {
            $search->record_found === true => ['label' => 'Record Found', 'flag' => true, 'clear' => false],
            $search->record_found === false => ['label' => 'Clear', 'flag' => false, 'clear' => true],
            default => ['label' => 'Completed', 'flag' => false, 'clear' => false],
        };
    }

    /** Label shown above the findings of a per-entry result (employer, school, ...). */
    public function entryTitle(?ApplicantEntry $entry): ?string
    {
        return $entry ? (new SectionSchema($entry->section_key))->summary($entry->data) : null;
    }

    private function pdf(string $view, array $data)
    {
        $data['reports'] = $this;
        $data['generatedAt'] = now();

        $pdf = Pdf::loadView($view, $data)
            ->setPaper('letter')
            ->setOption(['isRemoteEnabled' => false, 'chroot' => base_path(), 'defaultFont' => 'DejaVu Sans', 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true]);

        // Page numbers ("Page 2 of 5") drawn on every page after layout.
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 42, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        return $pdf;
    }

    private function stream(Document $doc, string $name): Response
    {
        return Storage::disk($doc->disk)->download($doc->path, $name, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function fileName(Order $order, string $what): string
    {
        $who = preg_replace('/[^A-Za-z0-9]+/', '-', $order->applicant->last_name.'-'.$order->applicant->first_name);

        return trim(preg_replace('/[^A-Za-z0-9]+/', '-', $what), '-').'-'.$who.'-'.$order->reference.'.pdf';
    }
}
