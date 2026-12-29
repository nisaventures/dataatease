<?php

namespace App\Support;

/** Consent wording supplied by Data At Ease (round 24), used by the migration and the starting data. */
final class ConsentWording
{
    public const AUTHORIZATION_TITLE = 'Authorization for Employment Screening';

    public const AUTHORIZATION = <<<'TXT'
I, {applicant}, acknowledge receipt of the Disclosure Regarding Employment Screening and “A Summary of Your Rights Under the Fair Credit Reporting Act.”

By my signature below, I authorize the procurement of consumer reports and/or investigative consumer reports by {company} (the “Company/Employer”) and the preparation of such reports by Data At Ease, the consumer reporting agency (the “CRA”). I authorize, without reservation, law enforcement agencies, academic institutions, data repositories, credit bureaus, courts (federal, state, and local), government agencies, licensing bureaus, information service bureaus, employers, and others having information about me to furnish any and all information about me to the CRA when requested. I understand and authorize that these reports may be obtained and prepared at any time after receipt of this authorization and during my employment, if hired, unless prohibited by applicable law or I withdraw my authorization in writing.

If you are a resident of, or will work for the Company/Employer in, Minnesota, Oklahoma, or California, please email info@dataatease.com if you would like to receive a copy of your Employment Screening report.

I agree that a photocopy or facsimile of this authorization, whether signed electronically or by hand, has the same authority as the original. If employed by the Company/Employer, I agree that this authorization will remain in effect throughout my employment unless prohibited by applicable law or I withdraw my authorization in writing.

I authorize Data At Ease, powered by Simpliverified, LLC, to conduct the Employment Screening described above. I acknowledge that I may request a hard copy of this Disclosure and Authorization form by emailing Data At Ease at info@dataatease.com.
TXT;
}
