# Filtrowanie ticketów bez aktywności ludzkiej (false-positive z "Automation for Jira")

## Problem

`ReportGenerator` bierze główne tickety (prefix z `MAIN_ISSUE_PREFIX`, np. `ISD-`) zwrócone
przez `REPORT_JQL` (przykładowo: `status = "At 3rd line support" AND updated >= -14d`) i buduje
z nich raport na Confluence. Pole `updated` w Jirze zmienia się także wtedy, gdy komentarz
dodaje bot "Automation for Jira" (np. automatyczne przypomnienia/notyfikacje), a nie tylko przy
faktycznej ludzkiej aktywności. To powoduje, że część ticketów w raporcie jest false-positive —
nie doszła do nich żadna realna zmiana w danym okresie, tylko wpis automatu.

## Cel

Przed dodaniem głównego ticketu do raportu zweryfikować, czy w ostatnich 10 komentarzach na tym
tickecie istnieje komentarz napisany przez kogoś innego niż bot, którego data utworzenia wypada
w skonfigurowanym oknie czasowym. Jeśli nie — ticket jest cicho pomijany (analogicznie do
ticketów już zaraportowanych).

## Zakres

- Weryfikacja dotyczy **tylko** głównych ticketów (prefix `MAIN_ISSUE_PREFIX`, np. `ISD-`)
  zwróconych przez `REPORT_JQL`.
- Linked issues (prefix `LINKED_ISSUE_PREFIX`, np. `IBX-`) **nie** są objęte tą weryfikacją.

## Kryterium

Ticket zostaje w raporcie wtedy i tylko wtedy, gdy wśród jego **10 najnowszych komentarzy**
istnieje przynajmniej jeden, dla którego:

1. `author.accountType !== 'app'` (autor nie jest botem/integracją — identyfikacja po typie
   konta, nie po nazwie wyświetlanej, żeby być odpornym na zmianę nazwy bota), **oraz**
2. `created` tego komentarza wypada nie wcześniej niż `HUMAN_COMMENT_LOOKBACK_DAYS` dni od teraz.

Jeśli żaden z 10 najnowszych komentarzy nie spełnia obu warunków (wszystkie są od bota, albo
komentarz od człowieka jest starszy niż okno), ticket jest odfiltrowywany.

Ticket bez żadnych komentarzy jest odfiltrowywany (nie ma dowodu na ludzką aktywność).

## Architektura

Nowy serwis `App\Jira\JiraHumanActivityChecker`, wywoływany w `ReportGenerator::generate()`
zaraz po sprawdzeniu `alreadyReported`, przed rozwiązywaniem linked issues — tak, żeby dla
odfiltrowanych ticketów nie wykonywać już żadnych dodatkowych zapytań (linked issues, pull
requesty).

### Zmiany w `JiraIssueRepository`

Nowa metoda:

```php
public function getRecentComments(string $issueKey, int $maxResults = 10): array
```

Wywołuje `GET /rest/api/3/issue/{issueKey}/comment` z `orderBy=-created` i
`maxResults=$maxResults`, zwraca tablicę `comments` z odpowiedzi (lub `[]`).

### Nowy serwis `JiraHumanActivityChecker`

```php
final readonly class JiraHumanActivityChecker
{
    public function __construct(
        private JiraIssueRepository $repository,
        private AppConfig $config,
    ) {}

    public function hasRecentHumanComment(string $issueKey): bool
    {
        $comments = $this->repository->getRecentComments($issueKey, 10);

        $threshold = new \DateTimeImmutable(
            sprintf('-%d days', $this->config->humanActivityLookbackDays)
        );

        foreach ($comments as $comment) {
            if (($comment['author']['accountType'] ?? null) === 'app') {
                continue;
            }

            $created = new \DateTimeImmutable($comment['created']);

            if ($created >= $threshold) {
                return true;
            }
        }

        return false;
    }
}
```

### Zmiany w `ReportGenerator::generate()`

```php
foreach ($mainIssues as $mainIssue) {
    if (isset($alreadyReported[$mainIssue->key])) {
        continue;
    }

    if (!$this->activityChecker->hasRecentHumanComment($mainIssue->key)) {
        continue;
    }

    // ... dalej bez zmian (resolve linked issues, pull requesty, budowa ReportRowDTO)
}
```

Konstruktor `ReportGenerator` dostaje nową zależność `JiraHumanActivityChecker $activityChecker`.

### Konfiguracja

Nowy parametr `HUMAN_COMMENT_LOOKBACK_DAYS` (int, domyślnie `14`) w `.env` i `.env.example`,
niezależny od treści `REPORT_JQL` (żeby zmiana JQL nie wymagała zmiany logiki filtrowania).

`AppConfig` dostaje nową właściwość `public int $humanActivityLookbackDays` — dodaną na końcu
listy parametrów konstruktora (żeby nie zaburzać kolejności istniejących, pozycyjnych argumentów
w `config/services.php`).

`config/services.php`:
- dodanie `(int) $_ENV['HUMAN_COMMENT_LOOKBACK_DAYS']` do argumentów `AppConfig`,
- `$container->autowire(JiraHumanActivityChecker::class)->setPublic(true);` w sekcji Jira.

## Obsługa błędów

Brak specjalnej obsługi błędów — wywołanie `getRecentComments` przechodzi przez istniejący
`JiraClient::get()`, który już mapuje wyjątki HTTP na `JiraException`. Błąd przy sprawdzaniu
aktywności jednego ticketu ma takie same konsekwencje jak błąd przy pobieraniu jego danych
(`getIssue`) — przerywa generowanie raportu. To zachowanie jest konsekwentne z resztą
`ReportGenerator` i nie wymaga dodatkowej logiki.

## Bez zmian

- Cache'owanie (`CACHE_TTL`/`DEV_CACHE_TTL`) — zapytanie o komentarze wykonywane jest raz per
  główny ticket, tak jak istniejące `getIssue()`, bez cache'u.
- Linked issues i pull requesty — logika bez zmian.
- Mechanizm `alreadyReported` — bez zmian, sprawdzany przed nowym filtrem.

## Testowanie

- Testy jednostkowe dla `JiraHumanActivityChecker::hasRecentHumanComment()`:
  - brak komentarzy → `false`,
  - wszystkie komentarze od bota (`accountType === 'app'`) → `false`,
  - komentarz od człowieka, ale starszy niż okno → `false`,
  - komentarz od człowieka w oknie czasowym, wśród/za komentarzami bota → `true`,
  - komentarz od człowieka dokładnie na granicy okna (`created === threshold`) → `true` (warunek
    `>=`).
- Test integracyjny/jednostkowy `ReportGenerator`: main issue bez ludzkiej aktywności jest
  pomijany i nie generuje wywołań `resolve()`/`getPullRequests()`.
