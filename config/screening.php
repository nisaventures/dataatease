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
        'identity' => ['label' => 'Personal details', 'repeatable' => false, 'description' => 'Legal name, date of birth, phone, email and national ID (SSN in the US).'],
        'address' => ['label' => 'Current address', 'repeatable' => false, 'description' => 'Current residential address with autocomplete and ZIP lookup.'],
        'address_history' => ['label' => 'Address history', 'repeatable' => true, 'description' => 'Previous addresses covering a number of years.'],
        'employment' => ['label' => 'Employment history', 'repeatable' => true, 'description' => 'Employers, dates, position, contact permission.'],
        'education' => ['label' => 'Education', 'repeatable' => true, 'description' => 'Institutions, degrees and graduation dates.'],
        'reference' => ['label' => 'Professional references', 'repeatable' => true, 'description' => 'Name, relationship, phone, email and company.'],
        'licence' => ['label' => 'Professional licences', 'repeatable' => true, 'description' => 'Licence number, type, issuing state and agency.'],
        'driver_licence' => ['label' => "Driver's licence (MVR)", 'repeatable' => false, 'description' => 'Licence number and issuing state.'],
        'documents' => ['label' => 'Identity documents', 'repeatable' => true, 'description' => 'Photo ID and supporting documents.'],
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
];
