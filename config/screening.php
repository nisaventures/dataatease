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

    'product_categories' => [
        'verification' => 'Verifications',
        'criminal' => 'Criminal & civil records',
        'sanctions' => 'Sanctions & exclusions',
        'registry' => 'Registries & watch lists',
        'identity' => 'Identity & address',
        'credit' => 'Credit',
        'drug' => 'Drug testing',
        'other' => 'Other',
    ],

    /*
    | Applicant information sections. A product can require any of these.
    | "repeatable" sections collect several entries (e.g. one per employer).
    */
    'sections' => [
        'identity' => ['label' => 'Personal details', 'repeatable' => false, 'description' => 'Legal name, date of birth, phone, email, and national ID (SSN in the US).'],
        'address' => ['label' => 'Current address', 'repeatable' => false, 'description' => 'Current residential address with autocomplete and ZIP lookup.'],
        'address_history' => ['entry' => 'previous address', 'label' => 'Address history', 'repeatable' => true, 'description' => 'Previous addresses covering a number of years.'],
        'employment' => ['entry' => 'employer', 'label' => 'Employment history', 'repeatable' => true, 'description' => 'Employers, dates, positions, and permission to contact.'],
        'education' => ['entry' => 'school', 'label' => 'Education', 'repeatable' => true, 'description' => 'Institutions, degrees, and graduation dates.'],
        'reference' => ['entry' => 'reference', 'label' => 'Professional references', 'repeatable' => true, 'description' => 'Name, relationship, phone, email, and company.'],
        'licence' => ['entry' => 'license', 'label' => 'Professional licenses', 'repeatable' => true, 'description' => 'License number, type, issuing state, and agency.'],
        'driver_licence' => ['label' => "Driver's license (MVR)", 'repeatable' => false, 'description' => 'License number and issuing state.'],
        'documents' => ['entry' => 'document', 'label' => 'Identity documents', 'repeatable' => true, 'description' => 'Photo ID and supporting documents.'],
    ],

    /* Field types available in product result forms. */
    'field_types' => [
        'yes_no' => 'Yes / No',
        'text' => 'Short text',
        'textarea' => 'Long text',
        'date' => 'Date',
        'select' => 'Choice list',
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
            'first_name' => ['label' => 'First name', 'type' => 'text', 'required' => true, 'max' => 100, 'autocomplete' => 'given-name', 'half' => true],
            'middle_name' => ['label' => 'Middle name', 'type' => 'text', 'max' => 100, 'autocomplete' => 'additional-name', 'half' => true],
            'last_name' => ['label' => 'Last name', 'type' => 'text', 'required' => true, 'max' => 100, 'autocomplete' => 'family-name', 'half' => true],
            'other_names' => ['label' => 'Other names used', 'type' => 'text', 'max' => 255, 'hint' => 'Maiden or previous names, if any.', 'half' => true],
            'date_of_birth' => ['label' => 'Date of birth', 'type' => 'date', 'required' => true, 'autocomplete' => 'bday', 'past' => true, 'half' => true],
            'phone' => ['label' => 'Phone', 'type' => 'tel', 'required' => true, 'max' => 40, 'autocomplete' => 'tel', 'half' => true],
            'email' => ['label' => 'Email', 'type' => 'email', 'required' => true, 'max' => 255, 'autocomplete' => 'email'],
            'id_country' => ['label' => 'Country that issued your ID number', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'national_id' => ['label' => 'Social Security number or national ID number', 'type' => 'national_id', 'required_when' => ['id_country', '=', 'US'], 'hint' => 'US: 9-digit SSN. Stored encrypted.', 'half' => true],
        ],
        'address' => [
            'line1' => ['label' => 'Street address', 'type' => 'address_line1', 'required' => true, 'max' => 255, 'autocomplete' => 'address-line1', 'hint' => 'Start typing and choose your address, or enter it manually.'],
            'line2' => ['label' => 'Apartment, suite, unit', 'type' => 'text', 'max' => 255, 'autocomplete' => 'address-line2'],
            'postal_code' => ['label' => 'ZIP / postal code', 'type' => 'postal_code', 'required' => true, 'max' => 20, 'autocomplete' => 'postal-code', 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'autocomplete' => 'address-level2', 'half' => true],
            'state' => ['label' => 'State / region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'autocomplete' => 'address-level1', 'half' => true],
            'moved_in' => ['label' => 'Living here since', 'type' => 'month', 'past' => true, 'half' => true],
        ],
        'address_history' => [
            'line1' => ['label' => 'Street address', 'type' => 'address_line1', 'required' => true, 'max' => 255],
            'line2' => ['label' => 'Apartment, suite, unit', 'type' => 'text', 'max' => 255],
            'postal_code' => ['label' => 'ZIP / postal code', 'type' => 'postal_code', 'required' => true, 'max' => 20, 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
            'from' => ['label' => 'Lived here from', 'type' => 'month', 'required' => true, 'past' => true, 'half' => true],
            'to' => ['label' => 'Lived here until', 'type' => 'month', 'required' => true, 'past' => true, 'after' => 'from', 'half' => true],
        ],
        'employment' => [
            'employer' => ['label' => 'Employer', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'position' => ['label' => 'Job title', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / region', 'type' => 'state', 'max' => 120, 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'phone' => ['label' => 'Employer phone', 'type' => 'tel', 'max' => 40, 'half' => true],
            'start' => ['label' => 'Start date', 'type' => 'month', 'required' => true, 'past' => true, 'half' => true],
            'is_current' => ['label' => 'I currently work here', 'type' => 'checkbox', 'half' => true],
            'end' => ['label' => 'End date', 'type' => 'month', 'required' => true, 'past' => true, 'after' => 'start', 'show_when' => ['is_current', '!=', '1'], 'half' => true],
            'supervisor' => ['label' => 'Supervisor name and title', 'type' => 'text', 'max' => 255, 'half' => true],
            'may_contact' => ['label' => 'May we contact this employer?', 'type' => 'yes_no', 'required' => true],
            'leaving_reason' => ['label' => 'Reason for leaving', 'type' => 'textarea', 'max' => 1000, 'show_when' => ['is_current', '!=', '1']],
        ],
        'education' => [
            'institution' => ['label' => 'School, college or university', 'type' => 'text', 'required' => true, 'max' => 255],
            'city' => ['label' => 'City', 'type' => 'text', 'required' => true, 'max' => 120, 'half' => true],
            'state' => ['label' => 'State / region', 'type' => 'state', 'max' => 120, 'half' => true],
            'country_code' => ['label' => 'Country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'degree' => ['label' => 'Degree or qualification', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'major' => ['label' => 'Major / field of study', 'type' => 'text', 'max' => 255, 'half' => true],
            'start' => ['label' => 'Attended from', 'type' => 'month', 'past' => true, 'half' => true],
            'end' => ['label' => 'Attended until', 'type' => 'month', 'after' => 'start', 'half' => true],
            'graduated' => ['label' => 'Did you graduate?', 'type' => 'yes_no', 'required' => true],
            'graduation' => ['label' => 'Graduation date', 'type' => 'month', 'required' => true, 'past' => true, 'show_when' => ['graduated', '=', 'yes'], 'half' => true],
        ],
        'reference' => [
            'name' => ['label' => 'Full name', 'type' => 'text', 'required' => true, 'max' => 255, 'half' => true],
            'relationship' => ['label' => 'Relationship to you', 'type' => 'text', 'required' => true, 'max' => 120, 'hint' => 'For example: former manager, colleague.', 'half' => true],
            'company' => ['label' => 'Company', 'type' => 'text', 'max' => 255, 'half' => true],
            'years_known' => ['label' => 'Years known', 'type' => 'number', 'min' => 0, 'max' => 80, 'half' => true],
            'phone' => ['label' => 'Phone', 'type' => 'tel', 'required' => true, 'max' => 40, 'half' => true],
            'email' => ['label' => 'Email', 'type' => 'email', 'max' => 255, 'half' => true],
        ],
        'licence' => [
            'licence_type' => ['label' => 'License type', 'type' => 'text', 'required' => true, 'max' => 255, 'hint' => 'For example: Registered Nurse.', 'half' => true],
            'number' => ['label' => 'License number', 'type' => 'text', 'required' => true, 'max' => 100, 'half' => true],
            'country_code' => ['label' => 'Issuing country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'state' => ['label' => 'Issuing state / region', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
            'agency' => ['label' => 'Issuing agency or board', 'type' => 'text', 'max' => 255, 'half' => true],
            'expires' => ['label' => 'Expiration date', 'type' => 'date', 'half' => true],
        ],
        'driver_licence' => [
            'number' => ['label' => "Driver's license number", 'type' => 'text', 'required' => true, 'max' => 60, 'half' => true],
            'country_code' => ['label' => 'Issuing country', 'type' => 'country', 'required' => true, 'default' => 'US', 'half' => true],
            'state' => ['label' => 'Issuing state', 'type' => 'state', 'required_when' => ['country_code', '=', 'US'], 'max' => 120, 'half' => true],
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
