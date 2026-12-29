# Changelog

## 0.1.0

First regular release.

- Retain the viewer-visible research-link and event filtering from beta.3.
- Verify ordinary member and editor access as well as guest and administrator access, including confidential records and facts.
- Provide a regular-release installation ZIP with compatibility metadata and a checksum in the release notes.

## 0.1.0-beta.3

Privacy and installation readiness beta.

- Restrict research links to records, names and events visible to the current viewer; exclude pending deletions and hidden family records.
- Use visible event values rather than hidden note text to identify military research suggestions.
- Explain that opening a search link sends its displayed terms to the external provider.
- Add synthetic privacy and encoded-link regression checks, official webtrees 2.2.7/2.2.8 module smoke tests and a validated installation ZIP including composer.json.

## 0.1.0-beta.2

Search quality improvement beta.

- Reworked Google searches to avoid overly broad generic genealogy results.
- Added record-focused Google queries using event words, year ranges and reduced place terms.
- Added a looser Google fallback search for cases where exact searches are too narrow.
- Improved Trove newspaper searches by using name phrases, event wording and date ranges.
- Improved FamilySearch record searches by passing structured birth/death year and place fields where available.
- Reduced over-specific searches by using shorter place names instead of full place strings.
- Added better event-specific wording for death notices, obituaries, marriages, probate, military and cemetery records.

## 0.1.0-beta.1

Initial public beta.

- Added Potts Source Finder individual-page tab.
- Added general person research searches.
- Added event-aware source suggestions based on event type, date and place.
- Added region detection for common Australian, New Zealand, UK, Irish, Dutch, USA and Canadian places.
- Added direct and assisted search link types.
- Added support for sources such as Trove, Papers Past, FamilySearch, Find a Grave, BillionGraves, Internet Archive, Google Books, Victoria BDM, NSW BDM, Queensland BDM, NZ BDM, GRO, FreeBMD, Scotland’s People, IrishGenealogy, PROV, NAA, AWM, CWGC and UK National Archives.
- Added Custom Module Manager update metadata.
