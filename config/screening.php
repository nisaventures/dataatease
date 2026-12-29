<?php

/*
|--------------------------------------------------------------------------
| Screening configuration vocabulary
|--------------------------------------------------------------------------
|
| The building blocks the Configuration Studio works with. Products choose
| which applicant sections they need; form templates arrange pages; result
| forms are built from the field types below. Adding a new section type
| here makes it available to every product and template.
|
*/

return [

    // Search categories live in the product_categories table (Products > Search categories).

    /*
    | Applicant information sections. A product can require any of these.
    | "repeatable" sections collect several entries (e.g. one per employer).
    */
    'sections' => [
        'identity' => ['label' => 'Personal Details', 'repeatable' => false, 'description' => 'Legal name, date of birth, phone, email, and Social Security Number (SSN).'],
        'address' => ['label' => 'Current Address', 'repeatable' => false, 'description' => 'Current residential address with autocomplete and ZIP lookup.'],
        'address_history' => ['entry' => 'previous address', 'label' => 'Address History', 'repeatable' => true, 'description' => 'Previous addresses covering a number of years.'],
        'employment' => ['entry' => 'employer', 'label' => 'Employment History', 'repeatable' => true, 'description' => 'Employers, dates, positions, and permission to contact.'],
        'education' => ['entry' => 'school', 'label' => 'Education', 'repeatable' => true, 'description' => 'Institutions, degrees, and graduation dates.'],
        'reference' => ['entry' => 'reference', 'label' => 'Professional References', 'repeatable' => true, 'description' => 'Name, relationship, phone, email, and company.'],
        'licence' => ['entry' => 'license', 'label' => 'Professional Licenses', 'repeatable' => true, 'description' => 'License number, type, issuing state, and agency.'],
        'driver_licence' => ['label' => "Driver's License (MVR)", 'repeatable' => false, 'description' => 'License number and issuing state.'],
        'documents' => ['entry' => 'document', 'label' => 'Identity Documents', 'repeatable' => true, 'description' => 'Photo ID and supporting documents.'],
    ],

    /* Field types available in product result forms. */
    'field_types' => [
        'yes_no' => 'Yes / No',
        'text' => 'Short Text',
        'textarea' => 'Long Text',
        'date' => 'Date',
        'end_date' => 'End Date or Currently Employed',
        'select' => 'Choice List',
        'number' => 'Number',
    ],

    /* Applicant form page types used by the form builder. */
    'page_types' => [
        'content' => 'Information page',
        'consent' => 'Consent / disclosure',
        'signature' => 'E-signature',
        'section' => 'Applicant information section',
        'product_sections' => 'Sections required by ordered products',
        'documents' => 'Document upload',
        'review' => 'Review and submit',
    ],

    'currency' => 'USD',

    /* Data migration (Part 10): the old admin/upload folder on this server. */
    'legacy_upload_path' => env('LEGACY_UPLOAD_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Applicant section fields
    |--------------------------------------------------------------------------
    |
    | The form engine renders and validates every section from these
    | definitions. Types: text, email, tel, date, month (YYYY-MM), select,
    | country, state, yes_no, checkbox, textarea, number, national_id,
    | address_line1 (address autocomplete), postal_code (ZIP lookup).
    | "show_when" hides a field (and its requirement) unless the condition
    | holds: [other field, '=' or '!=', value].
    |
    */
    'section_fields' => [
        'identity' => [
            'first_name' => ['label' => 'First Name', 'type' => 'text', 'required' => true, 'max' => 100, 'autocomplete' => 'given-name', 'half' => true],
            'middle_name' => ['label' => 'Middle Name', 'type' => 'text', 'max' => 100, 'autocomplete' => 'additional-name', 'half' => true],
            'last_name' => ['label' => 'Last Name', 'type' => 'text', 'required' => true, 'max' => 100, 'autocomplete' => 'family-name', 'half' => true],
            // Round 24: Other Names Used and Country of Issue were removed; the SSN takes their place and is always required.
            'national_id' => ['label' => 'Social Security Number (SSN)', 'type' => 'national_id', 'required' => true, 'hint' => '9 digits, for example, 123-45-6789. Stored encrypted.', 'half' => true],
            'date_of_birth' => ['label' => 'Date of Birth', 'type' => 'date', 'required' => true, 'autocomplete' => 'bday', 'past' => true, 'half' => true],
            'phone' => ['label' => 'Phone', 'type' => 'tel', 'required' => true, 'max' => 40, 'autocomplete' => 'tel', 'half' => true],
            'email' => ['label' => 'Email', 'type' => 'email', 'required' => true, 'max' => 255, 'autocomplete' => 'email'],
        ],
        'address' => [
            'line1' => ['label' => 'Street Address', 'type' => 'address_line1', 'required' => true, 'max' => 255, 'autocomplete' => 'address-line1', 'hint' => 'Start typing and choose your address, or enter it manually.'],
            'line2' => ['label' => 'Apartment, Suite, Unit', 'type' => 'text', 'max' => 255, 'autocomplete' => 'address-line2'],
            'postal_code' => ['label' => 'ZIP / Postal Code', 'type' => 'postal_code', 'required' => true, 'max' => 20, 'autocomplete' => 'postal-code', 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'autocomplete' => 'address-level2', 'half' => true],
            'state' => ['label' => 'State / Region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'autocomplete' => 'address-level1', 'half' => true],
            'moved_in' => ['label' => 'Living Here Since', 'type' => 'month', 'past' => true, 'half' => true],
        ],
        'address_history' => [
            'line1' => ['label' => 'Street Address', 'type' => 'address_line1', 'required' => true, 'max' => 255],
            'line2' => ['label' => 'Apartment, Suite, Unit', 'type' => 'text', 'max' => 255],
            'postal_code' => ['label' => 'ZIP / Postal Code', 'type' => 'postal_code', 'required' => true, 'max' => 20, 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / Region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
            'from' => ['label' => 'Lived Here From', 'type' => 'month', 'required' => true, 'past' => true, 'half' => true],
            'to' => ['label' => 'Lived Here Until', 'type' => 'month', 'required' => true, 'past' => true, 'after' => 'from', 'half' => true],
        ],
        'employment' => [
            'employer' => ['label' => 'Employer', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'position' => ['label' => 'Job Title', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'supervisor' => ['label' => 'Supervisor Name and Title', 'type' => 'text', 'max' => 255, 'half' => true],
            'phone' => ['label' => 'Employer Phone', 'type' => 'tel', 'max' => 40, 'half' => true],
            // Round 25: the employer's full address, found as you type (like Current Address).
            'line1' => ['label' => 'Employer Street Address', 'type' => 'address_line1', 'required' => true, 'max' => 255, 'autocomplete' => 'off', 'hint' => 'Start typing and choose the address, or enter it manually.'],
            'line2' => ['label' => 'Suite, Floor, Unit', 'type' => 'text', 'max' => 255, 'autocomplete' => 'off'],
            'postal_code' => ['label' => 'ZIP / Postal Code', 'type' => 'postal_code', 'required' => true, 'max' => 20, 'autocomplete' => 'off', 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / Region', 'type' => 'state', 'max' => 120, 'half' => true],
            'is_current' => ['label' => 'I currently work here', 'type' => 'checkbox'],
            'start' => ['label' => 'Start Date', 'type' => 'month', 'required' => true, 'past' => true, 'half' => true],
            'end' => ['label' => 'End Date', 'type' => 'month', 'required' => true, 'past' => true, 'after' => 'start', 'show_when' => ['is_current', '!=', '1'], 'half' => true],
            'may_contact' => ['label' => 'May we contact this employer?', 'type' => 'yes_no', 'required' => true],
            'leaving_reason' => ['label' => 'Reason for Leaving', 'type' => 'textarea', 'max' => 1000, 'show_when' => ['is_current', '!=', '1']],
        ],
        'education' => [
            'institution' => ['label' => 'School, College or University', 'type' => 'school', 'hint' => 'Start typing and choose your school, or enter it manually.', 'required' => true, 'max' => 255],
            // Round 25: a list of degrees (as on the earlier Data At Ease site) and the graduation date as Month and Year lists.
            'degree' => ['label' => 'Degree or Qualification', 'type' => 'choice', 'required' => true, 'half' => true, 'options' => [
                'GED', 'High School Diploma', 'Certificate', 'College', "Associate's Degree", 'Associate of Arts (A.A.)', 'Associate of Science (A.S.)',
                'Associate of Applied Science (A.A.S.)', "Bachelor's Degree", 'Bachelor of Arts (B.A.)', 'Bachelor of Science (B.S.)', "Master's Degree",
                'Master of Arts (M.A.)', 'Master of Science (M.S.)', 'Doctoral Degree', 'Professional Doctorate', 'Research Doctorate', 'Juris Doctor (J.D.)', 'Other',
            ]],
            'major' => ['label' => 'Major / Field of Study', 'type' => 'text', 'max' => 255, 'half' => true],
            'graduated' => ['label' => 'Did you graduate?', 'type' => 'yes_no', 'required' => true],
            'graduation' => ['label' => 'Graduation Date', 'type' => 'month_select', 'required' => true, 'past' => true, 'show_when' => ['graduated', '=', 'yes']],
            'start' => ['label' => 'Attended From', 'type' => 'month', 'past' => true, 'half' => true],
            'end' => ['label' => 'Attended Until', 'type' => 'month', 'after' => 'start', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / Region', 'type' => 'state', 'max' => 120, 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
        ],
        'reference' => [
            'name' => ['label' => 'Full Name', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'relationship' => ['label' => 'Relationship to You', 'type' => 'text', 'required' => true, 'max' => 120, 'hint' => 'For example: former manager, colleague.', 'half' => true],
            'company' => ['label' => 'Company', 'type' => 'text', 'max' => 255, 'half' => true],
            'years_known' => ['label' => 'Years Known', 'type' => 'number', 'min' => 0, 'max' => 80, 'half' => true],
            'phone' => ['label' => 'Phone', 'type' => 'tel', 'required' => true, 'max' => 40, 'half' => true],
            'email' => ['label' => 'Email', 'type' => 'email', 'max' => 255, 'half' => true],
        ],
        'licence' => [
            'licence_type' => ['label' => 'License Type', 'type' => 'text', 'required' => true, 'max' => 255, 'hint' => 'For example: Registered Nurse.', 'half' => true],
            'number' => ['label' => 'License Number', 'type' => 'text', 'required' => true, 'max' => 100, 'half' => true],
            'country_code' => ['label' => 'Issuing Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'state' => ['label' => 'Issuing State / Region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
            'agency' => ['label' => 'Issuing Agency or Board', 'type' => 'text', 'max' => 255, 'half' => true],
            'expires' => ['label' => 'Expiration Date', 'type' => 'date', 'half' => true],
        ],
        'driver_licence' => [
            'number' => ['label' => "Driver's license number", 'type' => 'text', 'required' => true, 'max' => 60, 'half' => true],
            'country_code' => ['label' => 'Issuing Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'state' => ['label' => 'Issuing State', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
        ],
    ],

    /* United States states and territories for the state list (US first in every list is handled by Country::forSelect). */
    'us_states' => [
        'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado',
        'CT' => 'Connecticut', 'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia',
        'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
        'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland', 'MA' => 'Massachusetts', 'MI' => 'Michigan',
        'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
        'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York', 'NC' => 'North Carolina',
        'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island',
        'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont',
        'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming',
        'PR' => 'Puerto Rico', 'GU' => 'Guam', 'VI' => 'U.S. Virgin Islands', 'AS' => 'American Samoa', 'MP' => 'Northern Mariana Islands',
    ],

    /* Applicant invitations and uploads. */
    'invitation_days' => (int) env('APPLICANT_INVITATION_DAYS', 14),
    'upload_max_kb' => 10240,
    'upload_mimes' => ['jpg', 'jpeg', 'png', 'pdf', 'heic', 'webp'],
];
