<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Notices printed at the end of every report PDF (round 25), stacked in this order:
 * WARNING when an SSN search is included, CAUTION when a criminal search is included,
 * and the DISCLAIMER always. Wording supplied by Data At Ease.
 */
final class ReportNotices
{
    public const WARNING = 'The SSN search in this report may not be used as the basis for an adverse action against an applicant. It should be used only to verify or correct an applicant’s information, or as a tool for further research of public records or other verifications.';

    public const CAUTION = 'Based on the information provided, Data At Ease/Simpliverified searched public records in the sources referenced herein for criminal history information, as permitted by federal and state law. A “Clear” result (no reportable records found) means that our researchers could not locate a record that matched the SSN and at least one other personal identifier (i.e., name or date of birth) for the subject in that jurisdiction. Further investigation in additional jurisdictions, or the use of additional identifying information, may be warranted. For assistance, please email assistance@dataatease.com.';

    public const DISCLAIMER = 'This report is furnished to you pursuant to the Agreement for Service between the parties and in compliance with the Fair Credit Reporting Act. It is furnished based upon your certification that you have a permissible purpose to obtain it. The information contained herein was obtained in good faith from sources deemed reliable, but its completeness and accuracy are not guaranteed.';

    /** @return list<array{0: string, 1: string}> [label, text] */
    public static function for(Collection $searches): array
    {
        $products = $searches->map(fn ($s) => $s->product)->filter();
        $notices = [];
        if ($products->contains(fn ($p) => self::isSsn($p->code, $p->name))) {
            $notices[] = ['WARNING', self::WARNING];
        }
        if ($products->contains(fn ($p) => self::isCriminal($p->category, $p->code, $p->name))) {
            $notices[] = ['CAUTION', self::CAUTION];
        }
        $notices[] = ['DISCLAIMER', self::DISCLAIMER];

        return $notices;
    }

    public static function isSsn(?string $code, ?string $name): bool
    {
        return (bool) preg_match('/\bssn\b|social security/i', str_replace('_', ' ', (string) $code).' '.$name);
    }

    /** Criminal searches (civil court searches are in the same category but are not criminal). */
    public static function isCriminal(?string $category, ?string $code, ?string $name): bool
    {
        $text = str_replace('_', ' ', (string) $code).' '.$name;

        return $category === 'criminal' && ! preg_match('/\bcivil\b/i', $text);
    }
}
