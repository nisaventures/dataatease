# Reference data

`postal-codes-US.tsv.gz`: United States ZIP codes (ZIP, place, state code, state name), one row per ZIP, used for the
built-in ZIP → city/state lookup. Source: [GeoNames](https://www.geonames.org/) postal code export
(`download.geonames.org/export/zip/US.zip`), licensed under Creative Commons Attribution 4.0. Loaded by
`PostalCodeSeeder`. Other countries fall back to Geoapify when an API key is configured.

`schools.tsv.gz`: high schools, colleges and universities (kind, name, city, state, country), used for the school
search on the Education page. Loaded by `SchoolSeeder` (also run by the `2026_12_17_000100_create_schools_table`
migration). Sources, all free to reuse:

- US colleges and universities: IPEDS Institutional Characteristics 2023 (`HD2023`), National Center for Education
  Statistics (public domain). Active institutions only.
- US public high schools: NCES Common Core of Data school directory 2022 (public domain), via the
  [Urban Institute Education Data Portal](https://educationdata.urban.org/) (`schools/ccd/directory`, school level 3).
- US private high schools: NCES Private School Survey 2021–22 (`pss2122_pu`, public domain), schools offering grade 12.
- Universities outside the US: [Hipo university-domains-list](https://github.com/Hipo/university-domains-list)
  (MIT license).

To refresh, download the newer files and rebuild the TSV with the same five tab-separated columns.
