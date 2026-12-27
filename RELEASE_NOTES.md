# Potts Source Finder 0.1.0-beta.2

Search quality improvement beta.

This release reworks the way search links are generated. The first beta worked functionally, but some of the results were too broad, especially Google results.

Changes in this release:

- Replaces generic Google searches with more record-focused searches.
- Uses exact name phrases, event-specific words and year ranges.
- Uses shorter place terms so searches are less brittle.
- Adds looser fallback Google searches when precise searches return poor results.
- Improves Trove newspaper searches with phrase and date-range query terms.
- Improves FamilySearch URLs with structured birth/death year and place fields where available.
- Improves event-specific wording for death notices, obituaries, marriage, probate, cemetery and military records.

This is still a beta release. It should be tested against a range of people and events before publishing a stable release.
