<?php

/**
 * Potts Source Finder for webtrees.
 *
 * Adds an event-aware research links tab to individual pages.
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\ModuleTabTrait;
use Fisharebest\Webtrees\Registry;
// Match the collection return type declared by the installed webtrees interface.
// Use a module-specific alias; do not alias or replace any core classes.
$collectionType = method_exists(ModuleTabInterface::class, 'supportedFacts')
    ? (new \ReflectionMethod(ModuleTabInterface::class, 'supportedFacts'))->getReturnType()
    : null;
$collectionClass = $collectionType instanceof \ReflectionNamedType
    ? $collectionType->getName()
    : \Illuminate\Support\Collection::class;
if (!class_exists('PottsSourceFinderFactsCollection', false)) {
    class_alias($collectionClass, 'PottsSourceFinderFactsCollection');
}

return new class extends AbstractModule implements ModuleCustomInterface, ModuleTabInterface {
    use ModuleCustomTrait;
    use ModuleTabTrait;

    private const VERSION = '0.1.0';
    private const LATEST_VERSION_URL = 'https://raw.githubusercontent.com/PottsNet/potts-source-finder/main/latest-version.txt';

    /** @var array<string> */
    private const SUPPORTED_EVENT_TAGS = [
        'BIRT', 'CHR', 'BAPM', 'ADOP',
        'MARR', 'DIV',
        'DEAT', 'BURI', 'CREM',
        'CENS', 'RESI', 'OCCU',
        'IMMI', 'EMIG', 'NATU',
        'MILI', '_MILT', 'WILL', 'PROB',
    ];

    public function title(): string
    {
        return I18N::translate('Potts Source Finder');
    }

    public function description(): string
    {
        return I18N::translate('Shows event-aware research links to reputable external genealogy and archive sites.');
    }

    public function customModuleAuthorName(): string
    {
        return 'Jason Potts';
    }

    public function customModuleVersion(): string
    {
        return self::VERSION;
    }

    public function customModuleLatestVersion(): string
    {
        return Registry::cache()->file()->remember(
            $this->name() . '-latest-version',
            function (): string {
                $latest = trim((string) @file_get_contents(self::LATEST_VERSION_URL));

                if (preg_match('/^v?(\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.\-]+)?)$/', $latest, $match) === 1) {
                    return $match[1];
                }

                return $this->customModuleVersion();
            },
            86400
        );
    }

    public function customModuleLatestVersionUrl(): string
    {
        return self::LATEST_VERSION_URL;
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/PottsNet/potts-source-finder';
    }

    public function defaultTabOrder(): int
    {
        return 60;
    }

    public function canLoadAjax(): bool
    {
        return false;
    }

    public function isGrayedOut(Individual $individual): bool
    {
        return false;
    }

    public function hasTabContent(Individual $individual): bool
    {
        return $individual->canShow() && $individual->canShowName();
    }

    public function supportedFacts(): PottsSourceFinderFactsCollection
    {
        return new PottsSourceFinderFactsCollection();
    }

    public function getTabContent(Individual $individual): string
    {
        // The module builds outbound search URLs; never derive them from a
        // record or name that the current viewer is not permitted to see.
        if (!$this->hasTabContent($individual)) {
            return '';
        }

        $name = $this->individualNameParts($individual);
        if ($name['full'] === '') {
            return '<div class="alert alert-info">' . $this->escape(I18N::translate('No visible name is available for this individual.')) . '</div>';
        }

        $events = $this->researchEvents($individual);
        $general = $this->generalSuggestions($name, $events);

        $html = '<style>' . $this->css() . '</style>';
        $html .= '<div class="psf-wrap">';
        $html .= '<div class="psf-intro">';
        $html .= '<h3>' . $this->escape(I18N::translate('Source finder')) . '</h3>';
        $html .= '<p>' . $this->escape(I18N::translate('These links launch targeted searches or open the right search page using the person, event, date and place details available in this tree. Review the search terms before opening a link: the external site receives them. These are research shortcuts, not proof that a record exists.')) . '</p>';
        $html .= '</div>';

        $html .= $this->renderSuggestionsCard(
            I18N::translate('General person searches'),
            I18N::translate('Broad searches that may help with books, newspapers, cemetery records and indexed genealogy collections.'),
            $general,
            true
        );

        if ($events === []) {
            $html .= '<div class="alert alert-info">' . $this->escape(I18N::translate('No dated or placed events were found for this individual.')) . '</div>';
        } else {
            $html .= '<h4 class="psf-section-title">' . $this->escape(I18N::translate('Event-aware searches')) . '</h4>';

            foreach ($events as $event) {
                $suggestions = $this->eventSuggestions($event, $name);

                if ($suggestions === []) {
                    continue;
                }

                $subtitle_parts = [];
                if ($event['date'] !== '') {
                    $subtitle_parts[] = $event['date'];
                }
                if ($event['place'] !== '') {
                    $subtitle_parts[] = $event['place'];
                }

                $subtitle = implode(' — ', $subtitle_parts);
                $html .= $this->renderSuggestionsCard($event['label'], $subtitle, $suggestions, false);
            }
        }

        $html .= '<div class="psf-note">' . $this->escape(I18N::translate('Tip: where a site does not support direct pre-filled searches, the link opens the best search page and displays the suggested terms to copy.')) . '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * @return array{full:string,given:string,surname:string}
     */
    private function individualNameParts(Individual $individual): array
    {
        $full = '';
        $given = '';
        $surname = '';

        // facts() applies both record and fact privacy. In particular, do not
        // use raw Individual::gedcom() or an unfiltered first NAME record.
        foreach ($individual->facts(['NAME'], false, null, true) as $fact) {
            if (!$fact instanceof Fact || !$fact->canShow() || $fact->isPendingDeletion()) {
                continue;
            }

            $raw = trim($fact->value());
            if ($raw === '') {
                continue;
            }

            $full = $this->normaliseWhitespace(str_replace(['/', '*'], [' ', ''], $raw));
            if ($full === '') {
                continue;
            }

            if (preg_match('/^(.*?)\s*\/(.*?)\//', $raw, $name_match) === 1) {
                $given = trim(str_replace('*', '', $name_match[1]));
                $surname = trim(str_replace('*', '', $name_match[2]));
            }
            break;
        }

        if ($given === '' || $surname === '') {
            $parts = preg_split('/\s+/', $full) ?: [];
            if ($given === '' && count($parts) > 1) {
                $given = (string) $parts[0];
            }
            if ($surname === '' && count($parts) > 1) {
                $surname = (string) end($parts);
            }
        }

        return [
            'full' => $full,
            'given' => $given,
            'surname' => $surname,
        ];
    }

    /**
     * @return array<int,array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int}>
     */
    private function researchEvents(Individual $individual): array
    {
        $events = [];
        $seen = [];

        $this->appendFacts($events, $seen, $individual->facts(self::SUPPORTED_EVENT_TAGS, false, null, true));

        foreach ($individual->spouseFamilies() as $family) {
            // SHOW_PRIVATE_RELATIONSHIPS can include hidden family records.
            // It must never grant access to the events used in search links.
            if ($family->canShow()) {
                $this->appendFacts($events, $seen, $family->facts(self::SUPPORTED_EVENT_TAGS, false, null, true));
            }
        }

        usort($events, static function (array $a, array $b): int {
            return $a['sort'] <=> $b['sort'];
        });

        return array_slice($events, 0, 14);
    }

    /**
     * @param array<int,array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int}> $events
     * @param array<string,bool> $seen
     */
    private function appendFacts(array &$events, array &$seen, iterable $facts): void
    {
        foreach ($facts as $fact) {
            if (!$fact instanceof Fact || !$fact->canShow() || $fact->isPendingDeletion()) {
                continue;
            }

            $gedcom = $fact->gedcom();
            $tag = $this->normaliseFactTag($fact, $gedcom);

            if ($tag === null || !in_array($tag, self::SUPPORTED_EVENT_TAGS, true)) {
                continue;
            }

            $date = trim(strip_tags($fact->date()->display()));
            if ($date === '') {
                $date = $this->extractGedcomLineValue($gedcom, 'DATE');
            }

            $place = trim(strip_tags($fact->place()->shortName()));
            if ($place === '') {
                $place = $this->extractGedcomLineValue($gedcom, 'PLAC');
            }

            if ($date === '' && $place === '') {
                continue;
            }

            $signature = sha1($tag . '|' . $date . '|' . $place);
            if (isset($seen[$signature])) {
                continue;
            }
            $seen[$signature] = true;

            $year = $this->extractYear($date);

            $events[] = [
                'tag' => $tag,
                'label' => $fact->label(),
                'date' => $date,
                'place' => $place,
                'year' => $year,
                'military' => stripos($fact->value(), 'military') !== false,
                'sort' => $this->eventSort($tag, $year),
            ];
        }
    }

    private function normaliseFactTag(Fact $fact, string $gedcom): ?string
    {
        $tag = strtoupper($fact->tag());

        if (str_contains($tag, ':')) {
            $parts = explode(':', $tag);
            $tag = (string) end($parts);
        }

        if ($tag !== '') {
            return $tag;
        }

        if (preg_match('/^1\s+([A-Z0-9_]+)/m', $gedcom, $match) === 1) {
            return strtoupper($match[1]);
        }

        return null;
    }

    private function extractGedcomLineValue(string $gedcom, string $tag): string
    {
        if (preg_match('/^2\s+' . preg_quote($tag, '/') . '\s+(.+)$/m', $gedcom, $match) === 1) {
            return trim($match[1]);
        }

        return '';
    }

    private function extractYear(string $date): string
    {
        if (preg_match('/\b(1[5-9][0-9]{2}|20[0-9]{2}|21[0-9]{2})\b/', $date, $match) === 1) {
            return $match[1];
        }

        return '';
    }

    private function eventSort(string $tag, string $year): int
    {
        $priority = match ($tag) {
            'BIRT', 'CHR', 'BAPM', 'ADOP' => 10,
            'MARR' => 20,
            'DEAT', 'BURI', 'CREM' => 30,
            'WILL', 'PROB' => 40,
            'MILI', '_MILT' => 50,
            'IMMI', 'EMIG', 'NATU' => 60,
            'CENS', 'RESI', 'OCCU' => 70,
            default => 90,
        };

        $year_int = $year === '' ? 9999 : (int) $year;

        return ($priority * 10000) + $year_int;
    }

    /**
     * @param array{full:string,given:string,surname:string} $name
     * @param array<int,array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int}> $events
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function generalSuggestions(array $name, array $events): array
    {
        $birth_year = '';
        $death_year = '';
        $birth_place = '';
        $death_place = '';

        foreach ($events as $event) {
            if ($event['tag'] === 'BIRT') {
                if ($birth_year === '' && $event['year'] !== '') {
                    $birth_year = $event['year'];
                }
                if ($birth_place === '' && $event['place'] !== '') {
                    $birth_place = $event['place'];
                }
            }
            if ($event['tag'] === 'DEAT') {
                if ($death_year === '' && $event['year'] !== '') {
                    $death_year = $event['year'];
                }
                if ($death_place === '' && $event['place'] !== '') {
                    $death_place = $event['place'];
                }
            }
        }

        $name_terms = $this->bestNamePhrase($name, true);
        $life_terms = trim($name_terms . ' ' . $birth_year . ' ' . $death_year);
        $google_record_terms = $this->googlePersonRecordTerms($name, $birth_year, $death_year, $birth_place, $death_place);
        $newspaper_terms = $this->newspaperPersonTerms($name, $birth_year, $death_year);

        return [
            $this->direct('Google — record-focused', $this->googleUrl($google_record_terms), $google_record_terms, I18N::translate('Best broad web search. Uses phrase matching, life years and record words while avoiding common low-value result types.')),
            $this->direct('FamilySearch records', $this->familySearchUrl($name, $birth_year, $death_year, $birth_place, $death_place), $life_terms, I18N::translate('Search indexed records using structured name, year and place fields.')),
            $this->direct('Find a Grave', $this->findAGraveUrl($name, $birth_year, $death_year), $life_terms, I18N::translate('Search cemetery memorials.')),
            $this->direct('Google Books', 'https://www.google.com/search?tbm=bks&q=' . rawurlencode($this->bookSearchTerms($name, $birth_year, $death_year)), $this->bookSearchTerms($name, $birth_year, $death_year), I18N::translate('Search books, directories and published family histories.')),
            $this->direct('Internet Archive', 'https://archive.org/search?query=' . rawurlencode($this->archiveSearchTerms($name, $birth_year, $death_year)), $this->archiveSearchTerms($name, $birth_year, $death_year), I18N::translate('Search digitised books, directories, magazines and local histories.')),
            $this->direct('Google — newspaper wording', $this->googleUrl($newspaper_terms), $newspaper_terms, I18N::translate('A looser search aimed at notices, obituaries and newspaper snippets.')),
        ];
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function eventSuggestions(array $event, array $name): array
    {
        $regions = $this->detectRegions($event['place']);
        $event_terms = $this->eventTerms($event, $name);
        $search_terms = $this->eventSearchTerms($event, $name);
        $suggestions = [];

        if ($this->isBdmEvent($event['tag'])) {
            $suggestions = array_merge($suggestions, $this->bdmSuggestions($event, $name, $regions, $event_terms));
        }

        if (isset($regions['AU'])) {
            $trove_terms = $this->troveTerms($event, $name);
            $suggestions[] = $this->direct('Trove newspapers', $this->troveUrl($trove_terms), $trove_terms, I18N::translate('Search Australian newspapers using a name phrase and date range where possible.'));
        }

        if (isset($regions['NZ'])) {
            $papers_past_terms = $this->newspaperEventTerms($event, $name);
            $suggestions[] = $this->direct('Papers Past', 'https://paperspast.natlib.govt.nz/newspapers?query=' . rawurlencode($papers_past_terms), $papers_past_terms, I18N::translate('Search New Zealand newspapers using a name phrase and event year.'));
        }

        if (isset($regions['GB']) || isset($regions['ENG']) || isset($regions['WLS']) || isset($regions['SCT'])) {
            $suggestions[] = $this->direct('The National Archives UK', 'https://discovery.nationalarchives.gov.uk/results/r?_q=' . rawurlencode($this->catalogueTerms($event, $name)), $this->catalogueTerms($event, $name), I18N::translate('Search UK archival catalogue records.'));
        }

        if (isset($regions['USA'])) {
            $suggestions[] = $this->direct('US National Archives catalogue', $this->googleUrl('site:catalog.archives.gov ' . $this->catalogueTerms($event, $name)), $this->catalogueTerms($event, $name), I18N::translate('Search United States archival catalogue pages.'));
        }

        if ($event['tag'] === 'MILI' || $event['tag'] === '_MILT' || $event['military']) {
            $suggestions = array_merge($suggestions, $this->militarySuggestions($event, $name, $regions, $search_terms));
        }

        if ($event['tag'] === 'WILL' || $event['tag'] === 'PROB') {
            $suggestions = array_merge($suggestions, $this->probateSuggestions($event, $regions, $search_terms, $name));
        }

        if ($event['tag'] === 'DEAT' || $event['tag'] === 'BURI' || $event['tag'] === 'CREM') {
            $suggestions[] = $this->direct('Find a Grave', $this->findAGraveUrl($name, '', $event['year']), $this->deathSearchTerms($event, $name), I18N::translate('Search cemetery memorials using the death or burial year where available.'));
            $suggestions[] = $this->direct('BillionGraves', $this->billionGravesUrl($name), $this->deathSearchTerms($event, $name), I18N::translate('Search cemetery headstone records.'));
        }

        $suggestions[] = $this->direct('FamilySearch records', $this->familySearchEventUrl($name, $event), $this->structuredFamilySearchTerms($event, $name), I18N::translate('Search indexed genealogy records using structured event details.'));
        $suggestions[] = $this->direct('Google — event record search', $this->googleUrl($search_terms), $search_terms, I18N::translate('Record-focused fallback search using a less brittle combination of name, event, year and place.'));
        $suggestions[] = $this->direct('Google — broad name/year search', $this->googleUrl($this->broadFallbackTerms($event, $name)), $this->broadFallbackTerms($event, $name), I18N::translate('Looser fallback search if the record-focused search is too narrow.'));

        return $this->dedupeSuggestions($suggestions);
    }

    /**
     * @param array<string,bool> $regions
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function bdmSuggestions(array $event, array $name, array $regions, string $terms): array
    {
        $suggestions = [];
        $event_kind = $this->bdmEventKind($event['tag']);
        $assisted_note = I18N::translate('Open the official search page and copy the suggested terms.');

        if (isset($regions['VIC'])) {
            $suggestions[] = $this->assisted('Victoria BDM', 'https://www.bdm.vic.gov.au/research-and-family-history/search-your-family-history', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
            $suggestions[] = $this->direct('PROV', $this->googleUrl('site:prov.vic.gov.au ' . $terms), $terms, I18N::translate('Search Public Record Office Victoria pages.'));
        }

        if (isset($regions['NSW'])) {
            $suggestions[] = $this->assisted('NSW BDM', 'https://familyhistory.bdm.nsw.gov.au/lifelink/familyhistory/search', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
            $suggestions[] = $this->direct('NSW State Archives', $this->googleUrl('site:records-primo.hosted.exlibrisgroup.com ' . $terms), $terms, I18N::translate('Search NSW State Archives index pages.'));
        }

        if (isset($regions['QLD'])) {
            $suggestions[] = $this->assisted('Queensland BDM', 'https://www.familyhistory.bdm.qld.gov.au/', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['SA'])) {
            $suggestions[] = $this->assisted('South Australian records', 'https://www.genealogysa.org.au/', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['WA'])) {
            $suggestions[] = $this->assisted('Western Australia BDM', 'https://www.wa.gov.au/organisation/department-of-justice/online-index-search-tool', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['TAS'])) {
            $suggestions[] = $this->assisted('Libraries Tasmania Names Index', 'https://librariestas.ent.sirsidynix.net.au/client/en_AU/names/', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['NZ'])) {
            $suggestions[] = $this->assisted('New Zealand BDM', 'https://bdmhistoricalrecords.dia.govt.nz/search/', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
            $suggestions[] = $this->direct('Archives New Zealand', $this->googleUrl('site:collections.archives.govt.nz ' . $terms), $terms, I18N::translate('Search Archives New Zealand collection pages.'));
        }

        if (isset($regions['ENG']) || isset($regions['WLS'])) {
            $suggestions[] = $this->assisted('GRO England and Wales', 'https://www.gro.gov.uk/gro/content/certificates/login.asp', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
            $suggestions[] = $this->assisted('FreeBMD', 'https://www.freebmd.org.uk/cgi/search.pl', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['SCT'])) {
            $suggestions[] = $this->assisted('Scotland’s People', 'https://www.scotlandspeople.gov.uk/search-our-records', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['IRL'])) {
            $suggestions[] = $this->assisted('IrishGenealogy civil records', 'https://civilrecords.irishgenealogy.ie/churchrecords/civil-search.jsp', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
        }

        if (isset($regions['NLD'])) {
            $suggestions[] = $this->assisted('WieWasWie', 'https://www.wiewaswie.nl/en/search/', $this->bdmTerms($event_kind, $event, $name), $assisted_note);
            $suggestions[] = $this->direct('Open Archives', 'https://www.openarch.nl/search.php?name=' . rawurlencode($name['full']), $this->bdmTerms($event_kind, $event, $name), I18N::translate('Search indexed Dutch and European records.'));
        }

        return $suggestions;
    }

    /**
     * @param array<string,bool> $regions
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function militarySuggestions(array $event, array $name, array $regions, string $terms): array
    {
        $suggestions = [];

        if (isset($regions['AU']) || isset($regions['NZ'])) {
            $suggestions[] = $this->direct('National Archives of Australia', $this->googleUrl('site:recordsearch.naa.gov.au ' . $terms), $terms, I18N::translate('Search Australian service, immigration and government records.'));
            $suggestions[] = $this->direct('Australian War Memorial', 'https://www.awm.gov.au/advanced-search?query=' . rawurlencode($terms), $terms, I18N::translate('Search Australian military collections.'));
        }

        $suggestions[] = $this->assisted('Commonwealth War Graves Commission', 'https://www.cwgc.org/find-records/find-war-dead/', trim($name['full'] . ' ' . $event['year']), I18N::translate('Open the war dead search page and copy the suggested terms.'));

        if (isset($regions['GB']) || isset($regions['ENG']) || isset($regions['WLS']) || isset($regions['SCT'])) {
            $suggestions[] = $this->direct('The National Archives UK', 'https://discovery.nationalarchives.gov.uk/results/r?_q=' . rawurlencode($terms), $terms, I18N::translate('Search UK military and service records.'));
        }

        return $suggestions;
    }

    /**
     * @param array<string,bool> $regions
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function probateSuggestions(array $event, array $regions, string $terms, array $name): array
    {
        $suggestions = [];

        if (isset($regions['VIC'])) {
            $suggestions[] = $this->direct('PROV probate', $this->googleUrl('site:prov.vic.gov.au probate ' . $terms), $terms, I18N::translate('Search Victorian probate and will records.'));
        }

        if (isset($regions['NSW'])) {
            $suggestions[] = $this->direct('NSW probate', $this->googleUrl('site:records-primo.hosted.exlibrisgroup.com probate ' . $terms), $terms, I18N::translate('Search NSW probate indexes.'));
        }

        if (isset($regions['GB']) || isset($regions['ENG']) || isset($regions['WLS'])) {
            $suggestions[] = $this->assisted('UK probate search', 'https://probatesearch.service.gov.uk/', $terms, I18N::translate('Open the probate search page and copy the suggested terms.'));
        }

        return $suggestions;
    }

    private function isBdmEvent(string $tag): bool
    {
        return in_array($tag, ['BIRT', 'CHR', 'BAPM', 'ADOP', 'MARR', 'DEAT', 'BURI', 'CREM'], true);
    }

    private function bdmEventKind(string $tag): string
    {
        return match ($tag) {
            'BIRT', 'CHR', 'BAPM', 'ADOP' => 'birth',
            'MARR' => 'marriage',
            'DEAT', 'BURI', 'CREM' => 'death',
            default => strtolower($tag),
        };
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function bdmTerms(string $kind, array $event, array $name): string
    {
        $parts = [
            'Event: ' . ucfirst($kind),
            'Given: ' . ($name['given'] !== '' ? $name['given'] : $name['full']),
            'Surname: ' . $name['surname'],
            'Year: ' . $event['year'],
            'Place: ' . $this->shortPlace($event['place'], 2),
        ];

        return trim(implode(' | ', array_filter($parts, static fn (string $part): bool => !str_ends_with($part, ': ') && !str_ends_with($part, 'Year: ') && !str_ends_with($part, 'Place: '))));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function eventTerms(array $event, array $name): string
    {
        $parts = [
            $this->bestNamePhrase($name, true),
            $event['year'],
            $this->shortPlace($event['place'], 2),
            $this->plainEventWord($event['tag']),
        ];

        return trim(implode(' ', array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function eventSearchTerms(array $event, array $name): string
    {
        $name_phrase = $this->bestNamePhrase($name, true);
        $place = $this->shortPlace($event['place'], 1);
        $range = $this->yearOrRange($event['year'], 2);
        $keywords = $this->eventKeywordGroup($event['tag']);
        $noise = $this->googleNoiseExclusions();

        $parts = [$name_phrase, $range, $place, $keywords, $noise];

        return trim(implode(' ', array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function broadFallbackTerms(array $event, array $name): string
    {
        $parts = [
            $this->bestNamePhrase($name, false),
            $event['year'],
            $this->shortPlace($event['place'], 1),
            'genealogy OR "family history"',
            '-facebook -linkedin -pinterest',
        ];

        return trim(implode(' ', array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function troveTerms(array $event, array $name): string
    {
        $parts = [$this->bestNamePhrase($name, true)];

        if ($event['year'] !== '') {
            $year = (int) $event['year'];
            $parts[] = 'date:[' . max(1803, $year - 2) . ' TO ' . ($year + 2) . ']';
        }

        if (in_array($event['tag'], ['DEAT', 'BURI', 'CREM'], true)) {
            $parts[] = '("death notice" OR obituary OR funeral)';
        } elseif ($event['tag'] === 'MARR') {
            $parts[] = '(marriage OR wedding)';
        } elseif (in_array($event['tag'], ['BIRT', 'CHR', 'BAPM'], true)) {
            $parts[] = '(birth OR born)';
        }

        return trim(implode(' ', $parts));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function newspaperEventTerms(array $event, array $name): string
    {
        $parts = [$this->bestNamePhrase($name, true), $event['year']];

        if (in_array($event['tag'], ['DEAT', 'BURI', 'CREM'], true)) {
            $parts[] = 'death OR obituary OR funeral';
        } elseif ($event['tag'] === 'MARR') {
            $parts[] = 'marriage OR wedding';
        }

        return trim(implode(' ', array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function catalogueTerms(array $event, array $name): string
    {
        return trim(implode(' ', array_filter([
            $this->bestNamePhrase($name, true),
            $event['year'],
            $this->shortPlace($event['place'], 1),
        ], static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function deathSearchTerms(array $event, array $name): string
    {
        return trim(implode(' ', array_filter([
            $this->bestNamePhrase($name, false),
            $event['year'],
            $this->shortPlace($event['place'], 1),
        ], static fn (string $part): bool => $part !== '')));
    }

    /**
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     * @param array{full:string,given:string,surname:string} $name
     */
    private function structuredFamilySearchTerms(array $event, array $name): string
    {
        return trim(implode(' | ', array_filter([
            'Given: ' . ($name['given'] !== '' ? $name['given'] : $name['full']),
            'Surname: ' . $name['surname'],
            'Event: ' . $this->plainEventWord($event['tag']),
            'Year: ' . $event['year'],
            'Place: ' . $this->shortPlace($event['place'], 2),
        ], static fn (string $part): bool => !str_ends_with($part, ': ') && !str_ends_with($part, 'Year: ') && !str_ends_with($part, 'Place: '))));
    }

    private function googlePersonRecordTerms(string|array $name, string $birth_year, string $death_year = '', string $birth_place = '', string $death_place = ''): string
    {
        if (is_array($name)) {
            $name_phrase = $this->bestNamePhrase($name, true);
        } else {
            $name_phrase = $this->quote($name);
        }

        $life = '';
        if ($birth_year !== '' && $death_year !== '') {
            $life = '(' . $birth_year . ' OR ' . $death_year . ')';
        } elseif ($birth_year !== '') {
            $life = $this->yearOrRange($birth_year, 2);
        } elseif ($death_year !== '') {
            $life = $this->yearOrRange($death_year, 2);
        }

        $place = $death_place !== '' ? $this->shortPlace($death_place, 1) : $this->shortPlace($birth_place, 1);

        return trim(implode(' ', array_filter([
            $name_phrase,
            $life,
            $place,
            '(genealogy OR "family history" OR obituary OR probate OR cemetery OR "birth death marriage")',
            $this->googleNoiseExclusions(),
        ], static fn (string $part): bool => $part !== '')));
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function newspaperPersonTerms(array $name, string $birth_year, string $death_year): string
    {
        $year = $death_year !== '' ? $death_year : $birth_year;
        return trim(implode(' ', array_filter([
            $this->bestNamePhrase($name, true),
            $year,
            '("death notice" OR obituary OR funeral OR wedding OR marriage)',
            '-facebook -linkedin -pinterest',
        ], static fn (string $part): bool => $part !== '')));
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function bookSearchTerms(array $name, string $birth_year, string $death_year): string
    {
        return trim(implode(' ', array_filter([
            $this->bestNamePhrase($name, true),
            $birth_year,
            $death_year,
            'genealogy OR "family history"',
        ], static fn (string $part): bool => $part !== '')));
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function archiveSearchTerms(array $name, string $birth_year, string $death_year): string
    {
        return trim(implode(' ', array_filter([
            $this->bestNamePhrase($name, true),
            $birth_year !== '' ? $birth_year : $death_year,
        ], static fn (string $part): bool => $part !== '')));
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function bestNamePhrase(array $name, bool $prefer_full): string
    {
        $full = $this->normaliseWhitespace($name['full']);
        $given = $this->normaliseWhitespace($name['given']);
        $surname = $this->normaliseWhitespace($name['surname']);
        $given_parts = preg_split('/\s+/', $given) ?: [];
        $first_given = (string) ($given_parts[0] ?? '');

        if (!$prefer_full && $first_given !== '' && $surname !== '') {
            return $this->quote($first_given . ' ' . $surname);
        }

        if ($full !== '') {
            return $this->quote($full);
        }

        if ($first_given !== '' && $surname !== '') {
            return $this->quote($first_given . ' ' . $surname);
        }

        return $this->quote(trim($given . ' ' . $surname));
    }

    private function shortPlace(string $place, int $parts): string
    {
        $pieces = array_values(array_filter(array_map(static fn (string $part): string => trim($part), explode(',', $place)), static fn (string $part): bool => $part !== ''));

        if ($pieces === []) {
            return '';
        }

        return implode(' ', array_slice($pieces, 0, $parts));
    }

    private function yearOrRange(string $year, int $spread): string
    {
        if ($year === '') {
            return '';
        }

        $year_int = (int) $year;
        $years = [];
        for ($i = -$spread; $i <= $spread; $i++) {
            $candidate = $year_int + $i;
            if ($candidate > 0) {
                $years[] = (string) $candidate;
            }
        }

        return '(' . implode(' OR ', $years) . ')';
    }

    private function eventKeywordGroup(string $tag): string
    {
        return match ($tag) {
            'BIRT' => '(birth OR born OR baptism OR christening)',
            'CHR', 'BAPM' => '(baptism OR christening OR birth OR born)',
            'MARR' => '(marriage OR married OR wedding)',
            'DIV' => '(divorce OR divorced)',
            'DEAT' => '(death OR died OR obituary OR "death notice" OR funeral)',
            'BURI', 'CREM' => '(burial OR cemetery OR grave OR funeral)',
            'CENS' => '(census OR residence)',
            'RESI' => '(residence OR directory OR electoral)',
            'OCCU' => '(occupation OR directory OR newspaper)',
            'IMMI', 'EMIG', 'NATU' => '(immigration OR emigrated OR naturalisation OR passenger)',
            'MILI', '_MILT' => '(military OR service OR soldier OR war)',
            'WILL', 'PROB' => '(will OR probate OR estate)',
            default => '(genealogy OR "family history")',
        };
    }

    private function plainEventWord(string $tag): string
    {
        return match ($tag) {
            'BIRT' => 'birth',
            'CHR', 'BAPM' => 'baptism',
            'MARR' => 'marriage',
            'DIV' => 'divorce',
            'DEAT' => 'death',
            'BURI' => 'burial',
            'CREM' => 'cremation',
            'CENS' => 'census',
            'RESI' => 'residence',
            'OCCU' => 'occupation',
            'IMMI' => 'immigration',
            'EMIG' => 'emigration',
            'NATU' => 'naturalisation',
            'MILI', '_MILT' => 'military',
            'WILL' => 'will',
            'PROB' => 'probate',
            default => strtolower($tag),
        };
    }

    private function googleNoiseExclusions(): string
    {
        return '-facebook -linkedin -pinterest -instagram -site:ancestry.com -site:myheritage.com -site:geni.com -site:wikitree.com';
    }

    private function normaliseWhitespace(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
    }

    /**
     * @return array<string,bool>
     */
    private function detectRegions(string $place): array
    {
        $p = mb_strtolower($place);
        $regions = [];

        $contains = static function (array $needles) use ($p): bool {
            foreach ($needles as $needle) {
                if (str_contains($p, $needle)) {
                    return true;
                }
            }

            return false;
        };

        if ($contains(['australia', 'new south wales', 'victoria', 'queensland', 'south australia', 'western australia', 'tasmania', 'northern territory', 'australian capital territory'])) {
            $regions['AU'] = true;
        }
        if ($contains(['victoria', ', vic'])) {
            $regions['AU'] = true; $regions['VIC'] = true;
        }
        if ($contains(['new south wales', ', nsw'])) {
            $regions['AU'] = true; $regions['NSW'] = true;
        }
        if ($contains(['queensland', ', qld'])) {
            $regions['AU'] = true; $regions['QLD'] = true;
        }
        if ($contains(['south australia', ', sa'])) {
            $regions['AU'] = true; $regions['SA'] = true;
        }
        if ($contains(['western australia', ', wa'])) {
            $regions['AU'] = true; $regions['WA'] = true;
        }
        if ($contains(['tasmania', ', tas'])) {
            $regions['AU'] = true; $regions['TAS'] = true;
        }
        if ($contains(['new zealand', 'aotearoa'])) {
            $regions['NZ'] = true;
        }
        if ($contains(['england', 'wales', 'united kingdom', 'great britain', 'britain'])) {
            $regions['GB'] = true;
        }
        if ($contains(['england'])) {
            $regions['GB'] = true; $regions['ENG'] = true;
        }
        if ($contains(['wales'])) {
            $regions['GB'] = true; $regions['WLS'] = true;
        }
        if ($contains(['scotland'])) {
            $regions['GB'] = true; $regions['SCT'] = true;
        }
        if ($contains(['ireland', 'northern ireland'])) {
            $regions['IRL'] = true;
        }
        if ($contains(['united states', 'usa', 'u.s.a.', 'america'])) {
            $regions['USA'] = true;
        }
        if ($contains(['canada'])) {
            $regions['CAN'] = true;
        }
        if ($contains(['netherlands', 'holland'])) {
            $regions['NLD'] = true;
        }

        return $regions;
    }

    /**
     * @param array<int,array{provider:string,type:string,url:string,terms:string,note:string}> $suggestions
     * @return array<int,array{provider:string,type:string,url:string,terms:string,note:string}>
     */
    private function dedupeSuggestions(array $suggestions): array
    {
        $result = [];
        $seen = [];

        foreach ($suggestions as $suggestion) {
            $key = $suggestion['provider'] . '|' . $suggestion['url'] . '|' . $suggestion['terms'];
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[] = $suggestion;
        }

        return array_slice($result, 0, 7);
    }

    /**
     * @return array{provider:string,type:string,url:string,terms:string,note:string}
     */
    private function direct(string $provider, string $url, string $terms, string $note): array
    {
        return [
            'provider' => $provider,
            'type' => 'direct',
            'url' => $url,
            'terms' => $terms,
            'note' => $note,
        ];
    }

    /**
     * @return array{provider:string,type:string,url:string,terms:string,note:string}
     */
    private function assisted(string $provider, string $url, string $terms, string $note): array
    {
        return [
            'provider' => $provider,
            'type' => 'assisted',
            'url' => $url,
            'terms' => $terms,
            'note' => $note,
        ];
    }

    private function googleUrl(string $terms): string
    {
        return 'https://www.google.com/search?q=' . rawurlencode($terms);
    }

    private function troveUrl(string $terms): string
    {
        return 'https://trove.nla.gov.au/search/category/newspapers?keyword=' . rawurlencode($terms);
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function familySearchUrl(array $name, string $birth_year, string $death_year, string $birth_place = '', string $death_place = ''): string
    {
        $params = [];
        if ($name['given'] !== '') {
            $params['q.givenName'] = $name['given'];
        }
        if ($name['surname'] !== '') {
            $params['q.surname'] = $name['surname'];
        }
        if ($birth_year !== '') {
            $params['q.birthLikeDate.from'] = (string) max(0, (int) $birth_year - 2);
            $params['q.birthLikeDate.to'] = (string) ((int) $birth_year + 2);
        }
        if ($birth_place !== '') {
            $params['q.birthLikePlace'] = $this->shortPlace($birth_place, 2);
        }
        if ($death_year !== '') {
            $params['q.deathLikeDate.from'] = (string) max(0, (int) $death_year - 2);
            $params['q.deathLikeDate.to'] = (string) ((int) $death_year + 2);
        }
        if ($death_place !== '') {
            $params['q.deathLikePlace'] = $this->shortPlace($death_place, 2);
        }

        if ($params === []) {
            $params['q.any'] = $name['full'];
        }

        return 'https://www.familysearch.org/search/record/results?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array{full:string,given:string,surname:string} $name
     * @param array{tag:string,label:string,date:string,place:string,year:string,military:bool,sort:int} $event
     */
    private function familySearchEventUrl(array $name, array $event): string
    {
        $birth_year = '';
        $birth_place = '';
        $death_year = '';
        $death_place = '';

        if (in_array($event['tag'], ['BIRT', 'CHR', 'BAPM'], true)) {
            $birth_year = $event['year'];
            $birth_place = $event['place'];
        } elseif (in_array($event['tag'], ['DEAT', 'BURI', 'CREM'], true)) {
            $death_year = $event['year'];
            $death_place = $event['place'];
        }

        return $this->familySearchUrl($name, $birth_year, $death_year, $birth_place, $death_place);
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function findAGraveUrl(array $name, string $birth_year, string $death_year): string
    {
        $params = [];
        if ($name['given'] !== '') {
            $params['firstname'] = $name['given'];
        }
        if ($name['surname'] !== '') {
            $params['lastname'] = $name['surname'];
        }
        if ($birth_year !== '') {
            $params['birthyear'] = $birth_year;
        }
        if ($death_year !== '') {
            $params['deathyear'] = $death_year;
        }

        return 'https://www.findagrave.com/memorial/search?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array{full:string,given:string,surname:string} $name */
    private function billionGravesUrl(array $name): string
    {
        $params = [];
        if ($name['given'] !== '') {
            $params['given_names'] = $name['given'];
        }
        if ($name['surname'] !== '') {
            $params['family_names'] = $name['surname'];
        }

        return 'https://billiongraves.com/search/results?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function quote(string $text): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        return '"' . str_replace('"', '', $text) . '"';
    }

    /**
     * @param array<int,array{provider:string,type:string,url:string,terms:string,note:string}> $suggestions
     */
    private function renderSuggestionsCard(string $title, string $subtitle, array $suggestions, bool $general): string
    {
        if ($suggestions === []) {
            return '';
        }

        $html = '<section class="psf-card' . ($general ? ' psf-general' : '') . '">';
        $html .= '<div class="psf-card-head">';
        $html .= '<h4>' . $this->escape(strip_tags($title)) . '</h4>';
        if ($subtitle !== '') {
            $html .= '<div class="psf-subtitle">' . $this->escape($subtitle) . '</div>';
        }
        $html .= '</div>';
        $html .= '<div class="psf-links">';

        foreach ($suggestions as $suggestion) {
            $badge = $suggestion['type'] === 'direct'
                ? I18N::translate('Direct search')
                : I18N::translate('Assisted search');
            $button = $suggestion['type'] === 'direct'
                ? I18N::translate('Search')
                : I18N::translate('Open site');

            $html .= '<div class="psf-link">';
            $html .= '<div class="psf-link-main">';
            $html .= '<div class="psf-provider">' . $this->escape($suggestion['provider']) . ' <span class="psf-badge">' . $this->escape($badge) . '</span></div>';
            $html .= '<div class="psf-note-text">' . $this->escape($suggestion['note']) . '</div>';
            if ($suggestion['terms'] !== '') {
                $html .= '<div class="psf-terms"><span>' . $this->escape(I18N::translate('Search terms:')) . '</span> <code>' . $this->escape($suggestion['terms']) . '</code></div>';
            }
            $html .= '</div>';
            $html .= '<a class="btn btn-primary btn-sm psf-button" href="' . $this->escape($suggestion['url']) . '" target="_blank" rel="noopener noreferrer">' . $this->escape($button) . '</a>';
            $html .= '</div>';
        }

        $html .= '</div>';
        $html .= '</section>';

        return $html;
    }

    private function css(): string
    {
        return <<<'CSS'
.psf-wrap{--psf-border:#d8dee8;--psf-muted:#64748b;--psf-bg:#ffffff;--psf-soft:#f8fafc;--psf-accent:#0f766e;--psf-accent2:#b7791f;display:block;max-width:1120px;margin:0 auto 1.5rem;}
.psf-intro{padding:1rem 1.1rem;margin-bottom:1rem;background:linear-gradient(135deg,rgba(15,118,110,.08),rgba(183,121,31,.08));border:1px solid var(--psf-border);border-radius:14px;}
.psf-intro h3{margin:.1rem 0 .45rem;font-weight:800;}
.psf-intro p{margin:0;color:#334155;line-height:1.45;}
.psf-section-title{margin:1.2rem 0 .75rem;font-weight:800;}
.psf-card{background:var(--psf-bg);border:1px solid var(--psf-border);border-radius:14px;margin-bottom:1rem;overflow:hidden;box-shadow:0 3px 14px rgba(15,23,42,.05);}
.psf-card-head{padding:.95rem 1.1rem;border-bottom:1px solid var(--psf-border);background:var(--psf-soft);}
.psf-card-head h4{margin:0;font-weight:800;font-size:1.05rem;}
.psf-subtitle{color:var(--psf-muted);font-size:.93rem;margin-top:.25rem;}
.psf-links{display:grid;grid-template-columns:1fr;}
.psf-link{display:flex;gap:1rem;align-items:center;justify-content:space-between;padding:.9rem 1.1rem;border-bottom:1px solid #edf2f7;}
.psf-link:last-child{border-bottom:0;}
.psf-provider{font-weight:800;margin-bottom:.2rem;}
.psf-badge{display:inline-block;font-size:.72rem;font-weight:800;letter-spacing:.01em;border-radius:999px;padding:.15rem .48rem;margin-left:.35rem;background:#e6fffb;color:#0f766e;border:1px solid #99f6e4;vertical-align:middle;}
.psf-note-text{font-size:.9rem;color:#475569;line-height:1.35;}
.psf-terms{font-size:.86rem;color:#475569;margin-top:.35rem;line-height:1.4;}
.psf-terms span{font-weight:700;}
.psf-terms code{white-space:normal;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:6px;padding:.08rem .32rem;color:#1e293b;}
.psf-button{white-space:nowrap;}
.psf-note{font-size:.9rem;color:#475569;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:.75rem 1rem;margin-top:1rem;}
@media (max-width: 700px){.psf-link{display:block}.psf-button{margin-top:.65rem}}
CSS;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
};
