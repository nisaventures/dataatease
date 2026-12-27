<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Order;
use App\Models\StaffUser;
use App\Support\Audit;
use App\Support\DateFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Corrections to a completed report (a typo in a name, a wrong date, wording
 * in the findings). The report keeps its Completed status; the PDF the client
 * downloads is regenerated from the corrected data. The version the client had
 * before is kept as an "earlier report version" file, for Data At Ease only.
 */
class ReportCorrection
{
    public function __construct(private Reports $reports, private CaseProcessing $processing) {}

    /**
     * @param  array{first_name?: string, middle_name?: ?string, last_name?: string, date_of_birth?: ?string}  $applicant
     * @param  array<int, array<string, mixed>>  $results  findings by result ID
     */
    public function correct(Order $order, array $applicant, array $results, StaffUser $staff, string $reason): bool
    {
        abort_unless($order->status === 'completed', 404);
        $order->load(['applicant', 'searches.product.resultFields', 'searches.results']);

        $person = $this->validateApplicant($applicant);
        $changes = [];
        $errors = [];
        foreach ($order->searches as $search) {
            foreach ($search->results->where('state', 'final') as $result) {
                if (! array_key_exists($result->id, $results)) {
                    continue;
                }
                try {
                    [$data, $labels] = $this->processing->validateFindings($search->product->resultFields, (array) $results[$result->id], true);
                } catch (ValidationException $e) {
                    foreach ($e->errors() as $key => $messages) {
                        $errors["results.{$result->id}.{$key}"] = $messages;
                    }

                    continue;
                }
                if ($data != ($result->data ?? [])) {
                    $changes[] = [$search, $result, $data, $labels];
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $order->applicant->fill($person);
        if (! $order->applicant->isDirty() && ! $changes) {
            return false;
        }

        $before = $this->reports->currentFullPdf($order);

        DB::transaction(function () use ($order, $changes, $staff, $reason, $before) {
            Audit::withReason($reason, function () use ($order, $changes, $staff) {
                $order->applicant->save();
                foreach ($changes as [$search, $result, $data, $labels]) {
                    $flag = $search->product->resultFields->firstWhere('is_record_flag', true);
                    $result->update(['data' => $data, 'labels' => $labels, 'updated_by' => $staff->id,
                        'record_found' => $flag && isset($data[$flag->key]) ? $data[$flag->key] === 'yes' : null]);
                    $this->processing->refreshRecordFound($search);
                    $search->log('edited', $staff, 'Report corrected');
                    // An uploaded PDF for this search would hide the correction: keep it as an earlier version.
                    $search->uploads()->update(['category' => 'report_version']);
                }
            });

            $name = 'Employment Screening Report before correction ('.now()->format('m-d-Y g-i A').').pdf';
            Document::storeContents($order, $before, $name, 'application/pdf', 'report_version', $staff);
            $order->reportUploads()->update(['category' => 'report_version']);
            Audit::event('report_corrected', $order, ['searches' => collect($changes)->map(fn ($c) => $c[0]->product->name)->unique()->values()->all()], $reason);
        });

        return true;
    }

    private function validateApplicant(array $input): array
    {
        $input = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $input);
        if (! empty($input['date_of_birth'])) {
            $input['date_of_birth'] = DateFormat::toIso($input['date_of_birth']);
        }

        return Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
        ], ['date_of_birth.date' => 'Enter the date as '.DateFormat::placeholder().'.'], ['first_name' => 'first name', 'last_name' => 'last name', 'date_of_birth' => 'date of birth'])->validate();
    }
}
