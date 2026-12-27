<?php

namespace App\Support;

/**
 * The Professional Reference questionnaire from the previous system, used to
 * set up the search's Result Form. Staff can change the questions afterwards
 * on the search's Result Form tab. Keys match the old database columns.
 */
final class ReferenceQuestions
{
    /** [key, question, type, required, record flag ("No" needs review)] */
    public const FIELDS = [
        ['verified', 'Reference Verified', 'yes_no', true, true],
        ['verified_by', 'Verified By', 'text', false, false],
        ['verified_on', 'Verified On', 'date', false, false],
        ['title', 'Job Title', 'text', false, false],
        ['works_at', 'Where did you work with the applicant?', 'text', false, false],
        ['known_for', 'How long have you known the applicant?', 'text', false, false],
        ['responsibilities', "Describe the responsibilities of the applicant's position.", 'textarea', false, false],
        ['attendance', "How was the applicant's attendance?", 'text', false, false],
        ['on_time', 'Was the applicant on time and dependable?', 'text', false, false],
        ['improve', "What would you consider to be the applicant's areas for improvement?", 'textarea', false, false],
        ['strengths', "What would you consider to be the applicant's three greatest strengths?", 'textarea', false, false],
        ['nature', "How would you describe the applicant's nature and personality?", 'textarea', false, false],
        ['stress', 'How does the applicant handle stress and pressure?', 'text', false, false],
        ['discipline', 'Was the applicant ever disciplined? If so, please explain.', 'textarea', false, false],
        ['promote', 'Would you recommend the applicant for promotion?', 'text', false, false],
        ['leaving', "What was the applicant's reason for leaving?", 'text', false, false],
        ['rehire', 'Would you rehire the applicant?', 'text', false, false],
        ['comment', 'Comment', 'textarea', false, false],
    ];

    /** Result field rows for the product seeder. */
    public static function resultFields(): array
    {
        return array_map(fn ($q) => [
            'key' => $q[0], 'label' => $q[1], 'type' => $q[2], 'is_required' => $q[3], 'is_record_flag' => $q[4], 'flag_when' => $q[4] ? 'no' : 'yes',
        ], self::FIELDS);
    }
}
