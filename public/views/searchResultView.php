<?php

use Src\Classes\Link;
use Src\Classes\Project\Icon;

/**
 * Ergebnisse der globalen Suche (Kopfzeile, ⌘K), geöffnet als Popup aus global.ts.
 * Treffer kommen nach Relevanz sortiert aus SearchController::search() und werden hier nach Art gruppiert;
 * die Reihenfolge der Gruppen folgt dem jeweils besten Treffer.
 *
 * @var array<int, array{data: array<string, mixed>, type: string, score: int}> $results
 * @var string|null $query
 */

$query = trim((string) ($query ?? ""));
/* Filter wie „type:kunde“ gehören nicht zum hervorgehobenen Begriff */
$highlightTerm = trim((string) preg_replace('/\w+:[^\s]+/', '', $query));

$esc = fn($value): string => htmlspecialchars(trim(strip_tags((string) $value)), ENT_QUOTES);

$excerpt = function ($value, int $length = 120) use ($esc): string {
    $text = preg_replace('/\s+/', ' ', trim(strip_tags((string) $value))) ?? "";
    if (mb_strlen($text) > $length) {
        $text = rtrim(mb_substr($text, 0, $length)) . " …";
    }
    return $esc($text);
};

/* hebt den Suchbegriff im bereits maskierten Text hervor */
$mark = function (string $escaped) use ($highlightTerm): string {
    if ($highlightTerm === "") {
        return $escaped;
    }
    $pattern = '/' . preg_quote(htmlspecialchars($highlightTerm, ENT_QUOTES), '/') . '/iu';
    return preg_replace($pattern, '<mark class="bg-warn-soft text-text rounded-[2px] px-0.5">$0</mark>', $escaped) ?? $escaped;
};

$groupLabels = [
    "auftrag" => ["label" => "Aufträge", "icon" => "clipboard-list"],
    "kunde" => ["label" => "Kunden", "icon" => "user"],
    "produkt" => ["label" => "Produkte", "icon" => "package"],
    "wiki_articles" => ["label" => "Wiki", "icon" => "book-open"],
];

$entries = [];
foreach ($results as $result) {
    $data = $result["data"];

    switch ($result["type"]) {
        case "auftrag":
            $entry = [
                "link" => Link::getPageLink("auftrag") . "?id=" . (int) $data["Auftragsnummer"],
                "title" => $esc($data["Auftragsbezeichnung"] ?? "") ?: "Ohne Bezeichnung",
                "meta" => $excerpt($data["Auftragsbeschreibung"] ?? ""),
                "number" => "Nr. " . (int) $data["Auftragsnummer"],
            ];
            break;
        case "kunde":
            $person = trim(($data["Vorname"] ?? "") . " " . ($data["Nachname"] ?? ""));
            $company = trim((string) ($data["Firmenname"] ?? ""));
            $entry = [
                "link" => Link::getPageLink("kunde") . "?id=" . (int) $data["Kundennummer"],
                "title" => $esc($company !== "" ? $company : $person) ?: "Ohne Namen",
                "meta" => $company !== "" ? $esc($person) : "",
                "number" => "Nr. " . (int) $data["Kundennummer"],
            ];
            break;
        case "produkt":
            $entry = [
                "link" => Link::getPageLink("produkt") . "?id=" . (int) $data["Nummer"],
                "title" => $esc($data["Bezeichnung"] ?? "") ?: "Ohne Bezeichnung",
                "meta" => trim($esc($data["Marke"] ?? "") . ($esc($data["Marke"] ?? "") !== "" && ($data["Beschreibung"] ?? "") !== "" ? " · " : "") . $excerpt($data["Beschreibung"] ?? "", 90)),
                "number" => "Nr. " . (int) $data["Nummer"],
            ];
            break;
        case "wiki_articles":
            $entry = [
                "link" => Link::getPageLink("wiki") . "#wiki-" . (int) $data["id"],
                "title" => $esc($data["title"] ?? "") ?: "Ohne Titel",
                "meta" => $excerpt($data["content"] ?? ""),
                "number" => "",
            ];
            break;
        default:
            continue 2;
    }

    $entries[$result["type"]][] = $entry;
}

$count = array_sum(array_map("count", $entries));

?>
<div class="flex flex-col min-h-0">
    <div class="pb-3 border-b border-line-soft">
        <h3 class="font-semibold">Suche nach „<?= $esc($query) ?>“</h3>
        <p class="field-hint"><?= $count === 0 ? "Keine Treffer" : ($count === 1 ? "1 Treffer" : "$count Treffer") ?></p>
    </div>

    <?php if ($count === 0): ?>
        <div class="py-8 text-center text-sm text-text-muted">
            <p>Zu diesem Begriff wurde nichts gefunden.</p>
            <p class="mt-1">Tipp: Mit <code class="font-mono text-text">type:kunde</code>, <code class="font-mono text-text">type:auftrag</code>, <code class="font-mono text-text">type:produkt</code> oder <code class="font-mono text-text">type:wiki</code> nur in einem Bereich suchen.</p>
        </div>
    <?php else: ?>
        <div class="flex flex-col gap-4 pt-3 overflow-y-auto pr-1">
            <?php foreach ($entries as $type => $group): ?>
                <section aria-label="<?= $groupLabels[$type]["label"] ?>">
                    <span class="group-label mb-1.5 flex items-center gap-1.5"><?= Icon::get($groupLabels[$type]["icon"], 14) ?><?= $groupLabels[$type]["label"] ?> <span class="font-normal normal-case tracking-normal text-text-muted">(<?= count($group) ?>)</span></span>
                    <ul class="flex flex-col gap-1">
                        <?php foreach ($group as $entry): ?>
                            <li>
                                <a href="<?= $entry["link"] ?>" class="flex items-start gap-3 px-3 py-2 rounded-control border border-transparent hover:bg-white hover:border-line-soft focus-visible:bg-white focus-visible:border-ink focus-visible:outline-none">
                                    <span class="flex-1 min-w-0">
                                        <span class="block font-semibold text-ink"><?= $mark($entry["title"]) ?></span>
                                        <?php if ($entry["meta"] !== ""): ?>
                                            <span class="block text-sm text-text-muted line-clamp-2"><?= $mark($entry["meta"]) ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($entry["number"] !== ""): ?>
                                        <span class="shrink-0 text-xs text-text-muted tabular-nums pt-0.5"><?= $entry["number"] ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
