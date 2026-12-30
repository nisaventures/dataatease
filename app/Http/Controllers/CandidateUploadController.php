<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentRequest;
use App\Services\Notifier;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The candidate's secure upload page (round 24): reached only with the emailed token,
 * which works until it expires. Files go to the order as "requested_document" (Data At
 * Ease only); nothing already uploaded is ever shown or downloadable here.
 */
class CandidateUploadController extends Controller
{
    public const MAX_FILES = 10;

    public function show(string $token): View
    {
        $docRequest = DocumentRequest::findByToken($token);
        if ($docRequest && $docRequest->submitted_at) {
            // Already sent: confirm it (right after sending, with the details) and keep the link closed.
            return view('upload.done', ['docRequest' => $docRequest, 'order' => $docRequest->order, 'received' => session('received'), 'sentNote' => session('sent_note', false)]);
        }
        if (! $docRequest || ! $docRequest->isOpen()) {
            return view('upload.unavailable', ['company' => $docRequest?->order?->company?->name]);
        }
        if (! $docRequest->opened_at) {
            $docRequest->forceFill(['opened_at' => now()])->save();
            Audit::event('document_request_opened', $docRequest->order, [], actor: $docRequest->order->applicant);
        }

        return view('upload.show', ['docRequest' => $docRequest, 'order' => $docRequest->order, 'token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse|JsonResponse|View
    {
        $docRequest = DocumentRequest::findByToken($token);
        if (! $docRequest || ! $docRequest->isOpen()) {
            return view('upload.unavailable', ['company' => $docRequest?->order?->company?->name]);
        }
        $data = $request->validate([
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
            // Files are optional (round 25): a message alone is fine, but something must be sent.
            'note' => ['nullable', 'required_without:files', 'string', 'max:2000'],
        ], [
            'note.required_without' => 'Attach a file or write a message.',
            'files.max' => 'Send up to '.self::MAX_FILES.' files at a time.',
            'files.*.mimes' => 'Upload photos (JPG, PNG, HEIC, WEBP) or PDFs.',
            'files.*.max' => 'Each file can be up to 10 MB.',
        ]);

        $order = $docRequest->order;
        $names = [];
        foreach ($request->file('files', []) as $file) {
            Document::store($order, $file, 'requested_document', $order->applicant);
            $names[] = $file->getClientOriginalName();
        }
        $notes = $docRequest->notes ?? [];
        if (trim((string) ($data['note'] ?? '')) !== '') {
            $notes[] = ['at' => now()->toIso8601String(), 'text' => trim($data['note'])];
        }
        $docRequest->forceFill(['notes' => $notes, 'submitted_at' => now(), 'files_count' => $docRequest->files_count + count($names)])->save();
        Audit::event('documents_received', $order, ['files' => count($names), 'note' => ! empty($data['note'])], actor: $order->applicant);
        app(Notifier::class)->documentsReceived($docRequest, count($names));

        $next = route('upload.show', $token);
        $sentNote = trim((string) ($data['note'] ?? '')) !== '';
        if ($request->expectsJson()) {
            session()->flash('received', $names);
            session()->flash('sent_note', $sentNote);

            return response()->json(['redirect' => $next]);
        }

        return redirect($next)->with('received', $names)->with('sent_note', $sentNote);
    }
}
