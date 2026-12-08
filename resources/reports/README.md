# Report notices

`fcra-summary-of-rights-*.png` / `.pdf`: *A Summary of Your Rights Under the Fair Credit Reporting Act*,
published by the Consumer Financial Protection Bureau (`files.consumerfinance.gov/f/documents/bcfp_consumer-rights-summary_2018-09.pdf`),
a US government work in the public domain. The pages are appended unchanged to every full Employment Screening report (RP-05).

Before go-live, confirm with counsel that this is the current version (and add any state notices required).
To update it, replace the PDF and regenerate the images:

    pdftoppm -r 110 -png fcra-summary-of-rights.pdf fcra-summary-of-rights
