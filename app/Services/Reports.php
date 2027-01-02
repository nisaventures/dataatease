<?php

namespace App\Services;

use App\Models\Applicant;
use App\Models\ApplicantEntry;
use App\Models\Company;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\SearchResult;
use App\Services\Application\SectionSchema;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\FilePreview;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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

    /**
     * Findings saved on a search that is not completed yet (Save & Keep Going, or a
     * reopened search): shown to the client and in the progress report, marked as not final.
     *
     * @return Collection<int, SearchResult>
     */
    public function inProgressFindings(OrderSearch $search): Collection
    {
        if ($search->isCompleted()) {
            return collect();
        }

        return $search->results->sortBy('id')->filter(fn ($r) => collect($r->data ?? [])->contains(fn ($v) => $v !== null && $v !== '' && $v !== []))->values();
    }

    /** A progress report can be downloaded while the order is being worked on. */
    public function progressAvailable(Order $order): bool
    {
        return $order->status === 'ongoing';
    }

    /**
     * Progress report while the order is Ongoing: every search with its
     * current status, and the findings of the searches already completed.
     * No ETAs or staff names (CLAUDE.md).
     */
    public function downloadProgress(Order $order, Model $by): Response
    {
        abort_unless($this->progressAvailable($order), 404, 'A progress report is available while the order is Ongoing.');
        Audit::event('report_downloaded', $order, ['type' => 'progress', 'version' => 'automatic'], actor: $by);

        return $this->pdf('reports.full', [
            'order' => $order,
            'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Progress Report',
            'progress' => true,
            'rightsPages' => [],
        ])->download($this->fileName($order, 'Employment Screening Progress Report'));
    }

    /** The uploaded PDF for a search, if its file is on the server (otherwise the automatic report is used). */
    public function searchUpload(OrderSearch $search): ?Document
    {
        $doc = $search->uploads()->first();

        return $doc && $doc->fileExists() ? $doc : null;
    }

    /** The uploaded full report, if its file is on the server (otherwise the automatic report is used). */
    public function fullUpload(Order $order): ?Document
    {
        $doc = $order->reportUploads()->first();

        return $doc && $doc->fileExists() ? $doc : null;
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

        return $this->pdf('reports.full', $this->fullData($order))->download($name);
    }

    /** The full report the client gets today (uploaded PDF or automatic), as PDF bytes. */
    public function currentFullPdf(Order $order): string
    {
        if ($upload = $this->fullUpload($order)) {
            return Storage::disk($upload->disk)->get($upload->path);
        }

        return $this->pdf('reports.full', $this->fullData($order))->output();
    }

    /**
     * The text Data At Ease last edited on the Edit Report page, if the client
     * still downloads the PDF made from it (null after a new upload or removal).
     *
     * @return array<string, string>|null
     */
    public function editedSource(Order $order): ?array
    {
        $upload = $this->fullUpload($order);
        $source = $order->documents()->where('category', 'report_source')->latest('id')->first();
        if (! $upload || ! $source) {
            return null;
        }
        $data = json_decode((string) Storage::disk($source->disk)->get($source->path), true);

        return is_array($data) && ($data['pdf'] ?? null) === $upload->uuid && is_array($data['regions'] ?? null) ? $data['regions'] : null;
    }

    /** The full report as an HTML page for the editor: the edited text if there is one, otherwise the text made from the case. */
    public function editorHtml(Order $order, bool $fromCase = false): string
    {
        $data = $this->fullData($order) + ['reports' => $this, 'generatedAt' => now(), 'editor' => true];
        $regions = $fromCase ? null : $this->editedSource($order);

        return view($regions ? 'reports.edited' : 'reports.full', $data + ['regions' => $regions])->render();
    }

    /** PDF bytes of the full report with the edited text. */
    public function editedPdf(Order $order, array $regions): string
    {
        return $this->pdf('reports.edited', $this->fullData($order) + ['regions' => $regions])->output();
    }

    private function fullData(Order $order): array
    {
        return [
            'order' => $order,
            'searches' => $order->searches()->with(['product.resultFields', 'results.entry'])->get(),
            'title' => 'Employment Screening Report',
            'rightsPages' => glob(resource_path('reports/fcra-summary-of-rights-*.png')) ?: [],
        ];
    }

    /** Signed authorization: every consent the applicant accepted, with the exact text and signing details (RP-07). */
    public function downloadAuthorization(Order $order, Model $by): Response
    {
        // A signed authorization uploaded for this order (on behalf, Batch Order or a later upload)
        // is the signed document itself: hand out that file rather than a generated summary page.
        $release = $order->documents()->where('category', 'signed_release')->latest('id')->first();
        if ($release) {
            Audit::event('authorization_downloaded', $order, ['document' => $release->uuid], actor: $by);
            $ext = strtolower(pathinfo((string) $release->original_name, PATHINFO_EXTENSION)) ?: 'pdf';

            return FilePreview::response($release, false, preg_replace('/\.pdf$/', '.'.$ext, $this->fileName($order, 'Signed authorization')));
        }
        abort_if($order->consents()->doesntExist(), 404);
        Audit::event('authorization_downloaded', $order, [], actor: $by);

        return $this->pdf('reports.authorization', [
            'order' => $order,
            'consents' => $order->consents()->with('version.document')->orderBy('signed_at')->get(),
            'release' => $order->documents()->where('category', 'signed_release')->first(),
            'title' => 'Signed Disclosure and Authorization',
            'compact' => true,
        ])->download($this->fileName($order, 'Signed authorization'));
    }

    /**
     * A blank Disclosure and Authorization for a company (round 25, Batch Order): the current
     * wording of the company's form, with lines for the applicant to print, sign and date.
     */
    public function blankReleasePdf(Company $company): string
    {
        $order = new Order(['company_id' => $company->id]);
        $order->setRelation('company', $company);
        $order->setRelation('formVersion', app(OrderPlacement::class)->formVersionFor($company));
        $order->setRelation('applicant', new Applicant(['first_name' => '______________________', 'last_name' => '']));

        return $this->pdf('reports.blank-release', [
            'order' => $order,
            'pages' => $order->releasePages(),
            'title' => 'Disclosure and Authorization',
            'compact' => true,
            'blank' => true,
        ])->output();
    }

    /** The authorization signed on screen by the applicant, as PDF bytes. */
    public function signedReleasePdf(Order $order, array $signing): string
    {
        return $this->pdf('reports.signed-release', [
            'order' => $order,
            'pages' => $order->releasePages(),
            'title' => 'Signed Disclosure and Authorization',
            'compact' => true,
        ] + $signing)->output();
    }

    /**
     * Plain-language result for summaries: Clear, Record Found, Verified, ...
     * "flag" means the search needs review; "clear" means a good outcome.
     * Each search's Result Form says which answer needs review: in a criminal
     * search a record found, in a verification a record NOT found.
     */
    public function outcome(OrderSearch $search): array
    {
        $verification = $search->product->foundIsGood();
        $finals = $search->results->where('state', 'final');
        $choice = $search->product->resultFields->first(fn ($f) => $f->type === 'select');
        // A chosen outcome ("Verified", "Unable to verify", "Negative", ...) is the clearest answer. Older
        // verification findings keep theirs under "outcome" even when the form no longer asks for it.
        $answer = fn ($r) => ($choice ? ($r->data[$choice->key] ?? null) : null) ?? ($verification ? ($r->data['outcome'] ?? null) : null);
        $values = $finals->map($answer)->filter()->unique()->values();
        $badValue = fn ($v) => preg_match('/discrep|unable|positive|dilute/i', $v);
        // Any flag question answered with its flag answer (a search can have several, e.g. attended and graduated).
        $flagFields = $search->product->resultFields->where('is_record_flag', true);
        $raised = fn ($r) => $flagFields->contains(fn ($f) => ($r->data[$f->key] ?? null) === $f->flagAnswer());

        if ($verification) {
            // Each finding is judged by its outcome when it has one, otherwise by the flag question ("No" needs review).
            $bad = $finals->contains(fn ($r) => ($v = $answer($r)) ? (bool) $badValue($v) : ($raised($r) || $r->record_found === false));
            $label = $values->isNotEmpty() ? $values->implode(' · ') : match (true) {
                $bad => 'Not Verified',
                $finals->contains(fn ($r) => $r->record_found === true) => 'Verified',
                default => 'Completed',
            };

            return ['label' => $label, 'flag' => $bad, 'clear' => ! $bad && $label !== 'Completed'];
        }

        if ($values->isNotEmpty()) {
            $bad = (bool) $search->record_found || $values->contains($badValue) || $finals->contains($raised);

            return ['label' => $values->implode(' · '), 'flag' => $bad, 'clear' => ! $bad && $search->record_found === false];
        }

        return match (true) {
            $search->record_found === true => ['label' => 'Record Found', 'flag' => true, 'clear' => false],
            $finals->contains($raised) => ['label' => 'Needs Review', 'flag' => true, 'clear' => false],
            $search->record_found === false => ['label' => 'Clear', 'flag' => false, 'clear' => true],
            default => ['label' => 'Completed', 'flag' => false, 'clear' => false],
        };
    }

    /** A saved finding as people read it: dates in the system format, Yes / No, "Currently employed". */
    public static function displayValue(mixed $value): string
    {
        return match (true) {
            $value === 'present' => 'Currently employed',
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 => DateFormat::display($value),
            in_array($value, ['yes', 'no'], true) => ucfirst($value),
            is_array($value) => implode(', ', $value),
            default => (string) $value,
        };
    }

    /** Label shown above the findings of a per-entry result (employer, school, ...). */
    /**
     * What the applicant gave for one entry, for the report (round 26): shown above what Data At Ease
     * verified. Addresses are joined into one line and dates into a period; empty answers are left out.
     *
     * @return array<string, string> label => value
     */
    public function providedFacts(?ApplicantEntry $entry): array
    {
        if (! $entry) {
            return [];
        }
        $schema = new SectionSchema($entry->section_key);
        $d = $entry->data ?? [];
        $v = fn (string $key) => ($d[$key] ?? '') === '' || ($d[$key] ?? null) === null ? null : $schema->display($key, $d[$key]);
        $place = fn (array $keys) => implode(', ', array_filter(array_map(fn ($k) => $k === 'country_code' && ($d[$k] ?? 'US') === 'US' ? null : $v($k), $keys))) ?: null;

        $facts = match ($entry->section_key) {
            'employment' => [
                'Employer' => $v('employer'),
                'Job Title' => $v('position'),
                'Dates of Employment' => $schema->period($d),
                'Supervisor' => $v('supervisor'),
                'Employer Phone' => $v('phone'),
                'Employer Address' => $place(['line1', 'line2', 'city', 'state', 'postal_code', 'country_code']),
                'May We Contact This Employer?' => $v('may_contact'),
                'Reason for Leaving' => ($d['is_current'] ?? '0') === '1' ? null : $v('leaving_reason'),
            ],
            'education' => [
                'School' => $v('institution'),
                'Degree or Qualification' => $v('degree'),
                'Major / Field of Study' => $v('major'),
                'Dates Attended' => $schema->period($d),
                'Location' => $place(['city', 'state', 'country_code']),
                'Graduated' => $v('graduated'),
                'Graduation Date' => ($d['graduated'] ?? '') === 'yes' ? $v('graduation') : null,
            ],
            default => collect($schema->fields())
                ->filter(fn ($f, $key) => SectionSchema::conditionHolds($f['show_when'] ?? null, $d) && ! in_array($f['type'], ['national_id', 'ssn'], true))
                ->mapWithKeys(fn ($f, $key) => [$f['label'] => $v($key)])->all(),
        };

        return array_filter($facts, fn ($value) => $value !== null && $value !== '' && $value !== '—');
    }

    public function entryTitle(?ApplicantEntry $entry): ?string
    {
        return $entry ? (new SectionSchema($entry->section_key))->summary($entry->data) : null;
    }

    private function pdf(string $view, array $data)
    {
        $data['reports'] = $this;
        $data['generatedAt'] = now();
        self::roomForPdf();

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

    /**
     * Building a PDF with images can need more memory and time than a shared host's
     * default (often 64 MB and 30 seconds): raise both for this request when lower.
     */
    public static function roomForPdf(): void
    {
        $limit = (string) ini_get('memory_limit');
        $bytes = match (strtoupper(substr($limit, -1))) {
            'G' => (int) $limit * 1073741824, 'M' => (int) $limit * 1048576, 'K' => (int) $limit * 1024, default => (int) $limit,
        };
        if ($limit !== '-1' && $bytes < 268435456) {
            @ini_set('memory_limit', '256M');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
    }

    private function stream(Document $doc, string $name): Response
    {
        $doc->abortIfMissing();

        return Storage::disk($doc->disk)->download($doc->path, $name, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function fileName(Order $order, string $what): string
    {
        $who = preg_replace('/[^A-Za-z0-9]+/', '-', $order->applicant->last_name.'-'.$order->applicant->first_name);

        return trim(preg_replace('/[^A-Za-z0-9]+/', '-', $what), '-').'-'.$who.'-'.$order->reference.'.pdf';
    }
}
