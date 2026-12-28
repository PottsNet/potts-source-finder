# Potts Source Finder for webtrees

Potts Source Finder adds an event-aware research tab to webtrees individual pages.

It looks at the person, their key events, dates and places, then builds targeted research links for reputable external genealogy and archive websites. The module does not scrape websites or import records. It simply helps researchers launch better searches faster.

## Features

- Adds a **Potts Source Finder** tab to individual pages.
- Builds general person searches using the individual's name and known birth/death years.
- Builds event-aware searches for births, baptisms, marriages, deaths, burials, census, residence, immigration, naturalisation, military, wills and probate.
- Detects common countries and regions from event places, including Australia, Australian states, New Zealand, England, Wales, Scotland, Ireland, the Netherlands, the USA and Canada.
- Provides direct searches where the external site supports useful query URLs.
- Provides assisted searches where the best option is to open the official search page and copy suggested search terms.
- Includes Custom Module Manager update metadata.

## Beta scope

This is an early beta. It focuses on useful research shortcuts rather than automated record searching.

Version 0.1.0-beta.2 improves the quality of generated searches. It now uses more record-focused Google queries, source-specific searches, cleaner place handling, date ranges and looser fallback searches when exact searches are too narrow.

Some websites do not support stable pre-filled search URLs. For those sites, the module opens the correct search page and shows suggested terms to copy.

## Installation

1. Download the release ZIP.
2. Extract it into your webtrees `modules_v4` folder.
3. Enable **Potts Source Finder** in **Control panel > Modules**.
4. Go to **Control panel > Modules > Tabs** and enable/order the tab if needed.
5. Open an individual page and select the **Potts Source Finder** tab.

## Notes

The module generates searches only from records, names and facts visible to the current viewer, excluding pending deletions. Opening an external link sends the displayed search terms to that provider; review them before proceeding, especially for living people. No search is executed automatically.

Search links are research aids only. They do not prove that a record exists. Always inspect the source, record details and citation quality before adding evidence to a family tree.

## Compatibility

Designed for webtrees 2.2.x.

## Support

Issues and suggestions can be raised at:

<https://github.com/PottsNet/potts-source-finder/issues>
