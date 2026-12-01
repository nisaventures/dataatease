# Reference data

`postal-codes-US.tsv.gz`: United States ZIP codes (ZIP, place, state code, state name), one row per ZIP, used for the
built-in ZIP → city/state lookup. Source: [GeoNames](https://www.geonames.org/) postal code export
(`download.geonames.org/export/zip/US.zip`), licensed under Creative Commons Attribution 4.0. Loaded by
`PostalCodeSeeder`. Other countries fall back to Geoapify when an API key is configured.
