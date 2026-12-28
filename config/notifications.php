<?php

/*
|--------------------------------------------------------------------------
| Notification events (Part 7)
|--------------------------------------------------------------------------
|
| audience:   client (client users), staff (Data At Ease users) or applicant.
| company:    the Client Settings switch that must be ON for the client to get it
|             (null = always on for clients).
| scope:      for client events, users choose "orders I placed" or "all orders".
| subject / body: default wording. Super Admin can change it under
|             Email templates, optionally per client. Placeholders:
|             {applicant} {reference} {client} {search} {client_reference} {reason} {link} {expires}
| Emails never contain SSNs, dates of birth, findings or document links:
| they point to the secure portal.
|
*/

return [
    'events' => [
        'applicant_reminder' => [
            'label' => 'Applicant Reminder', 'audience' => 'applicant',
            'description' => 'Reminds an invited applicant to complete the form before the link expires.',
            'subject' => '{client}: {applicant} – Reminder to complete your Employment Screening form',
            'body' => "This is a friendly reminder that {client} is waiting for your Employment Screening form. It takes about 5 minutes to complete.\n\nUse the button below to open the form. The link is valid until {expires}.",
            'action' => 'Open my secure form',
        ],
        'form_submitted' => [
            'label' => 'Applicant Form Submitted', 'audience' => 'client', 'company' => null,
            'description' => 'The applicant (or someone on their behalf) submitted the form; Data At Ease will start the searches.',
            'subject' => '{applicant} submitted the Employment Screening form',
            'body' => '{applicant} has submitted the Employment Screening form for Order ID {reference}. Data At Ease will now start the searches.',
            'action' => 'View the order',
        ],
        'form_submitted_staff' => [
            'label' => 'New Case to Start', 'audience' => 'staff',
            'description' => 'An applicant submitted the form: a new case is waiting in the Requested queue.',
            'subject' => 'New case: {applicant} ({client})',
            'body' => '{applicant} submitted the form for {client} (Order ID {reference}). The case is waiting in the Requested queue.',
            'action' => 'Open the case',
        ],
        'search_completed' => [
            'label' => 'Search Completed', 'audience' => 'client', 'company' => 'notify_search_completed',
            'description' => 'A search on an order has been completed, and its report is available.',
            'subject' => '{search} completed for {applicant}',
            'body' => 'The {search} for {applicant} (Order ID {reference}) has been completed. Its report is available in the Client Portal.',
            'action' => 'View the results',
        ],
        'order_completed' => [
            'label' => 'Order Completed', 'audience' => 'client', 'company' => 'notify_order_completed',
            'description' => 'All searches have been completed, and the full Employment Screening report is available.',
            'subject' => 'Employment Screening report ready: {applicant}',
            'body' => 'All searches for {applicant} (Order ID {reference}) have been completed. The full Employment Screening report is available in the Client Portal.',
            'action' => 'View the report',
        ],
        'report_reopened' => [
            'label' => 'Report Reopened', 'audience' => 'client', 'company' => 'notify_report_reopened',
            'description' => 'Data At Ease has reopened a completed search or order; an updated report will follow.',
            'subject' => 'Report reopened: {applicant}',
            'body' => 'Data At Ease has reopened {search} for {applicant} (Order ID {reference}). An updated report will be available when the work is completed.',
            'action' => 'View the order',
        ],
        'message_to_client' => [
            'label' => 'Message from Data At Ease', 'audience' => 'client', 'company' => null,
            'description' => 'Data At Ease sent a message about an order (for example, to request information).',
            'subject' => 'New message about {applicant} ({reference})',
            'body' => 'Data At Ease sent you a message about {applicant} (Order ID {reference}). Please read it in the Client Portal.',
            'action' => 'Read the message',
        ],
        'message_to_staff' => [
            'label' => 'Message from a Client', 'audience' => 'staff',
            'description' => 'A client sent a message about an order.',
            'subject' => 'Client message: {applicant} ({client})',
            'body' => '{client} sent a message about {applicant} (Order ID {reference}).',
            'action' => 'Open the case',
        ],
        'invoice_issued' => [
            'label' => 'Invoice Issued', 'audience' => 'client', 'company' => null, 'permission' => 'invoices.view',
            'description' => 'A new invoice is available in the Client Portal.',
            'subject' => 'Invoice {number} from Data At Ease',
            'body' => 'Invoice {number} for {amount} is available in the Client Portal. It is due on {due}.',
            'action' => 'View the invoice',
        ],
        'invoice_overdue' => [
            'label' => 'Payment Overdue', 'audience' => 'client', 'company' => null, 'permission' => 'invoices.view',
            'description' => 'An invoice is past its due date and still has a balance.',
            'subject' => 'Payment reminder: Invoice {number}',
            'body' => 'Our records show that invoice {number} was due on {due} and {amount} is still outstanding. If you have already paid, thank you, and please disregard this message.',
            'action' => 'View the invoice',
        ],
        'client_searches_changed' => [
            'label' => 'Client Added or Removed a Search', 'audience' => 'staff', 'channels' => ['database'],
            'description' => 'A client added searches to an order, or removed one, from the Client Portal.',
            'subject' => '{client} {change} {search} for {applicant}',
            'body' => '{client} {change} {search} for {applicant} (Order ID {reference}).',
            'action' => 'Open the case',
        ],
        'time_off_requested' => [
            'label' => 'Time Off Requested', 'audience' => 'staff', 'permission' => 'time-off.review', 'scope' => 'Requests to review',
            'description' => 'A staff member requested time off and it is waiting for review (reviewers only).',
            'subject' => 'Time off request: {staff} ({period})',
            'body' => '{staff} requested {type} for {period} ({days}). Please approve or reject it under Staff Quality > Time Off.',
            'action' => 'Review the request',
        ],
        'time_off_reviewed' => [
            'label' => 'Time Off Approved or Rejected', 'audience' => 'staff', 'scope' => 'My requests',
            'description' => 'Your time off request was approved or rejected.',
            'subject' => 'Your time off request was {decision}',
            'body' => 'Your request for {type} for {period} ({days}) was {decision}.{note}',
            'action' => 'View my time off',
        ],
        'case_assigned' => [
            'label' => 'Assigned to You', 'audience' => 'staff', 'scope' => 'Only me',
            'description' => 'Someone assigned a case or a search to you.',
            'subject' => 'Assigned to you: {applicant} ({client})',
            'body' => '{staff} {update}. Applicant: {applicant}, Order ID {reference}.',
            'action' => 'Open the case',
        ],
        'case_email_sent' => [
            'label' => 'Email Sent on a Case', 'audience' => 'staff', 'team' => true, 'defaults' => ['email' => false],
            'description' => 'A team member emailed an employer, school or reference, the applicant, or the client about a case.',
            'subject' => 'Email sent: {applicant} ({client})',
            'body' => '{staff} {update}. Applicant: {applicant}, Order ID {reference}.',
            'action' => 'Open the case',
        ],
        'case_updated' => [
            'label' => 'Case Updates from the Team', 'audience' => 'staff', 'team' => true, 'defaults' => ['email' => false],
            'description' => 'A team member completed or reopened a search, changed completed findings, added or removed a search, added a note, or completed or reopened a case.',
            'subject' => 'Case update: {applicant} ({client})',
            'body' => '{staff} {update}. Applicant: {applicant}, Order ID {reference}.',
            'action' => 'Open the case',
        ],
        'due_digest' => [
            'label' => 'Daily Due and Overdue Summary', 'audience' => 'staff',
            'description' => 'Each morning: cases assigned to you that are due soon or overdue (Operations leads get the whole list).',
            'subject' => 'Due today and overdue: {count} cases',
            'body' => "These cases are due soon or overdue against their target turnaround:\n\n{list}",
            'action' => 'Open the work queues',
        ],
    ],

    /* Applicant reminders: days after the invitation was sent. */
    'reminder_days' => [2, 5, 9],

    /* Daily staff summary, Atlanta time. */
    'digest_time' => '07:45',
];
