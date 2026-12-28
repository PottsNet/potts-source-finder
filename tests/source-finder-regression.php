<?php
declare(strict_types=1);

// Synthetic fixtures exercise the module's own privacy guards. The doubles
// deliberately return restricted facts/families, even though webtrees normally
// filters them; an explicit check must prevent them from reaching search URLs.
namespace Illuminate\Support {
    class Collection implements \IteratorAggregate {
        public function __construct(private array $items = []) {}
        public function getIterator(): \Traversable { yield from $this->items; }
    }
}
namespace Fisharebest\Webtrees\Module {
    abstract class AbstractModule {}
    interface ModuleCustomInterface {}
    interface ModuleTabInterface {}
    trait ModuleCustomTrait {}
    trait ModuleTabTrait {}
}
namespace Fisharebest\Webtrees {
    use Illuminate\Support\Collection;
    class I18N {
        public static function translate(string $s, mixed ...$args): string {
            return $args === [] ? $s : vsprintf($s, $args);
        }
    }
    class FixtureDate {
        public function __construct(private string $date) {}
        public function display(): string { return $this->date; }
    }
    class FixturePlace {
        public function __construct(private string $place) {}
        public function shortName(): string { return $this->place; }
    }
    class Fact {
        public function __construct(
            private string $tag,
            private string $value = '',
            private string $date = '',
            private string $place = '',
            private bool $visible = true,
            private bool $deleted = false,
            private string $extra = ''
        ) {}
        public function canShow(?int $access = null): bool { return $this->visible; }
        public function isPendingDeletion(): bool { return $this->deleted; }
        public function value(): string { $this->guard(); return $this->value; }
        public function tag(): string { $this->guard(); return 'INDI:' . $this->tag; }
        public function label(): string { $this->guard(); return $this->tag; }
        public function date(): FixtureDate { $this->guard(); return new FixtureDate($this->date); }
        public function place(): FixturePlace { $this->guard(); return new FixturePlace($this->place); }
        public function gedcom(): string {
            $this->guard();
            return "1 {$this->tag} {$this->value}\n2 DATE {$this->date}\n2 PLAC {$this->place}\n{$this->extra}";
        }
        public function baseTag(): string { return $this->tag; }
        private function guard(): void {
            if (!$this->visible || $this->deleted) {
                throw new \RuntimeException('Restricted/deleted fact was read');
            }
        }
    }
    class FixtureFamily {
        public function __construct(private bool $visible, private array $events) {}
        public function canShow(?int $access = null): bool { return $this->visible; }
        public function facts(array $filter = [], bool $sort = false, ?int $access = null, bool $ignoreDeleted = false): Collection {
            if (!$this->visible) {
                throw new \RuntimeException('Restricted family was read');
            }
            return new Collection($this->events);
        }
    }
    class Individual {
        public function __construct(
            private bool $visible,
            private bool $nameVisible,
            private array $facts,
            private array $families = []
        ) {}
        public function canShow(?int $access = null): bool { return $this->visible; }
        public function canShowName(?int $access = null): bool { return $this->nameVisible; }
        public function gedcom(): string { throw new \RuntimeException('Raw individual GEDCOM accessed'); }
        public function fullName(): string { throw new \RuntimeException('Unfiltered display name accessed'); }
        public function facts(array $filter = [], bool $sort = false, ?int $access = null, bool $ignoreDeleted = false): Collection {
            if (!$this->visible || !$this->nameVisible) {
                throw new \RuntimeException('Restricted individual facts accessed');
            }
            return new Collection(array_filter($this->facts, static fn (Fact $fact): bool =>
                $filter === [] || in_array($fact->baseTag(), $filter, true)));
        }
        public function spouseFamilies(?int $access = null): Collection { return new Collection($this->families); }
    }
}
namespace {
    use Fisharebest\Webtrees\Fact;
    use Fisharebest\Webtrees\FixtureFamily;
    use Fisharebest\Webtrees\Individual;
    function expect(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }
    $module = require dirname(__DIR__) . '/module.php';
    expect($module->customModuleVersion() === '0.1.0-beta.3', 'Unexpected module version');
    $name = new Fact('NAME', 'Éloise & Alice /O’Research/');
    $birth = new Fact('BIRT', '', '14 FEB 1880', 'Ballarat, Victoria, Australia');
    $hiddenName = new Fact('NAME', 'PrivateNameToken /RestrictedNameToken/', visible: false);
    $deletedName = new Fact('NAME', 'DeletedNameToken /DeletedSurnameToken/', deleted: true);
    $hiddenBirth = new Fact('BIRT', '', '1 JAN 1901', 'PrivatePlaceToken', visible: false);
    $deletedEvent = new Fact('RESI', '', '1 JAN 1902', 'DeletedPlaceToken', deleted: true);
    $privateFamily = new FixtureFamily(false, [new Fact('MARR', '', '1 JAN 1903', 'PrivateFamilyToken')]);
    $publicFamily = new FixtureFamily(true, [
        new Fact('MARR', '', '2 MAR 1900', 'VisibleFamilyPlaceToken, Victoria, Australia'),
        new Fact('DIV', '', '1 JAN 1904', 'PrivateFamilyEventToken', visible: false),
    ]);
    foreach ([new Individual(false, false, [$name, $birth]),
              new Individual(false, true, [$name, $birth]),
              new Individual(true, false, [$name, $birth])] as $restricted) {
        expect(!$module->hasTabContent($restricted), 'Restricted individual tab available');
        expect($module->getTabContent($restricted) === '', 'Restricted individual rendered');
    }
    $noName = new Individual(true, true, [$hiddenName, $deletedName, $birth]);
    $noNameHtml = $module->getTabContent($noName);
    expect(str_contains($noNameHtml, 'No visible name'), 'Missing visible-name fallback');
    expect(!str_contains($noNameHtml, 'href='), 'Search links without a visible name');
    $individual = new Individual(true, true, [$hiddenName, $deletedName, $name, $birth, $hiddenBirth, $deletedEvent], [$privateFamily, $publicFamily]);
    $html = $module->getTabContent($individual);
    expect($module->hasTabContent($individual), 'Visible tab missing');
    expect(str_contains($html, 'General person searches'), 'Visible general searches missing');
    expect(str_contains($html, 'VisibleFamilyPlaceToken'), 'Visible family event missing');
    expect(str_contains($html, 'Ballarat'), 'Visible individual event missing');
    expect(str_contains($html, 'Trove'), 'Australian research sources missing');
    expect(str_contains($html, 'Éloise &amp; Alice'), 'Name not HTML-escaped');
    $decoded = rawurldecode(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    foreach (['PrivateNameToken', 'RestrictedNameToken', 'DeletedNameToken', 'DeletedSurnameToken', 'PrivatePlaceToken', 'DeletedPlaceToken', 'PrivateFamilyToken', 'PrivateFamilyEventToken'] as $token) {
        expect(!str_contains($decoded, $token), 'Restricted data appeared: ' . $token);
    }
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $links = $dom->getElementsByTagName('a');
    $structured = false;
    foreach ($links as $link) {
        expect(str_starts_with($link->getAttribute('href'), 'https://'), 'Non-HTTPS search link');
        expect(str_contains($link->getAttribute('rel'), 'noreferrer'), 'Referrer protection missing');
        $url = $link->getAttribute('href');
        if (str_contains($url, 'familysearch.org/search/record/results?') &&
            str_contains($url, 'q.givenName=' . rawurlencode('Éloise & Alice')) &&
            str_contains($url, 'q.surname=' . rawurlencode('O’Research'))) {
            $structured = true;
        }
    }
    expect($links->length > 0 && $structured, 'Missing correctly encoded structured research link');
    $privateNote = new Fact('RESI', '', '2 JAN 1890', 'Victoria, Australia', extra: '2 NOTE military PrivateNoteToken');
    $noteOnly = $module->getTabContent(new Individual(true, true, [$name, $privateNote]));
    expect(!str_contains($noteOnly, 'Australian War Memorial'), 'Hidden note influenced military suggestions');
    $military = new Fact('MILI', 'military service', '1 JAN 1915', 'Victoria, Australia');
    $militaryHtml = $module->getTabContent(new Individual(true, true, [$name, $military]));
    expect(str_contains($militaryHtml, 'Australian War Memorial'), 'Visible military event lost');
    echo "Source Finder privacy, rendering and link-encoding regression checks passed.\n";
}
