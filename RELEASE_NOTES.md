# Potts Source Finder 0.1.0-beta.3

Privacy and installation readiness beta.

- Search terms now derive from the current viewer's visible name and facts, not raw individual GEDCOM. Restricted and pending-deletion facts and hidden family records are skipped.
- Only a visible military event or the visible value of an event can influence military source suggestions.
- Search links remain user-initiated. The interface explains that opening a link sends the displayed terms to the external search provider.
- Includes compatibility metadata in the tested installation ZIP.

Synthetic browser regression testing passed against official webtrees 2.2.7 and 2.2.8 using guest and administrator access. Installation ZIP validation also passed. This remains a beta intended for volunteer testing; review external search terms before following links and report any unexpected behaviour. No compatibility with webtrees 2.3 is claimed.
