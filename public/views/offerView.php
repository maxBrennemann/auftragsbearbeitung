<?php

use Src\Classes\Link;
use Src\Classes\Project\Address;
use Src\Classes\Project\Icon;
use Src\Classes\Project\Kunde;
use Src\Classes\Project\OfferGroup;

/** @var \Src\Classes\Project\Angebot $offer */
/** @var int $customerId */
/** @var string $history */
/** @var bool $wasSent */

$kundenlink = Link::getPageLink("kunde") . "?id=" . $customerId;
$customer = new Kunde($customerId);
$customerName = $customer->getFirmenname() ?: trim($customer->getVorname() . " " . $customer->getNachname());

$state = $offer->getState()->value;
$isFinal = $offer->getState()->isFinal();
$stateLabels = [
    "open" => "Offen",
    "accepted" => "Angenommen",
    "rejected" => "Abgelehnt",
    "expired" => "Abgelaufen",
];
$stateStamps = [
    "open" => "stamp-open",
    "accepted" => "stamp-ok",
    "rejected" => "stamp-danger",
    "expired" => "stamp-muted",
];
$validUntil = $offer->getValidUntil();
$offerNumber = $offer->getOfferNumber();

/* Fortschritt: angelegt -> abgeschlossen (Nummer vergeben) -> versendet -> Entscheidung des Kunden */
$steps = [
    ["label" => "Angelegt", "done" => true, "danger" => false],
    ["label" => $offerNumber > 0 ? "Nr. $offerNumber vergeben" : "Abgeschlossen", "done" => $offerNumber > 0, "danger" => false],
    ["label" => "Versendet", "done" => $wasSent, "danger" => false],
    [
        "label" => $isFinal ? ($stateLabels[$state] ?? $state) : "Angenommen",
        "done" => $isFinal,
        "danger" => $state === "rejected" || $state === "expired",
    ],
];

$offerAddresses = Address::getAllAdressesFormatted($customerId);
$offerContacts = Kunde::getContacts($customerId);
$offerGroups = OfferGroup::getForOffer($offer->getId());

?>
<div class="mx-2.5 mt-2 mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
        <span class="group-label text-text-muted">Angebot für <a href="<?= $kundenlink ?>" class="link-primary"><?= $customerName ?></a></span>
        <h2 class="page-title flex items-center gap-2">
            <?= $offerNumber > 0 ? "Angebot Nr. " . $offerNumber : "Neues Angebot" ?>
            <span class="stamp <?= $stateStamps[$state] ?? "stamp-open" ?>"><?= $stateLabels[$state] ?? $state ?></span>
        </h2>
        <p class="text-xs text-text-muted">
            Vom <?= date('d.m.Y', (int) strtotime($offer->getOfferDate())) ?>
            · gültig bis <?= $validUntil ? date('d.m.Y', (int) strtotime($validUntil)) : "–" ?>
            · Kunde <?= $customerId ?>
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (!$isFinal): ?>
            <button class="btn-secondary" data-fun="sendOffer" data-binding="true"><?= Icon::get("mail") ?>Per E-Mail senden</button>
            <button class="btn-primary" data-fun="storeOffer" data-binding="true"><?= Icon::get("check") ?>Angebot abschließen</button>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3">
    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Empfänger</h2>
            <a href="<?= $kundenlink ?>" class="link-primary text-sm">Zum Kunden</a>
        </div>
        <div class="sheet mb-4">
            <p class="font-semibold"><?= $customer->getFirmenname() ?></p>
            <p><?= $customer->getVorname() ?> <?= $customer->getNachname() ?></p>
            <p><?= $customer->getStrasse() ?> <?= $customer->getHausnummer() ?></p>
            <p><?= $customer->getPostleitzahl() ?> <?= $customer->getOrt() ?></p>
            <button class="btn-secondary btn-sm mt-2" data-binding="true" data-fun="addAltName"><?= Icon::get("pencil", 14) ?>Kopfzeile anpassen</button>
        </div>

        <div class="field-grid">
            <div class="field col-span-full">
                <label class="field-label" for="addressId">Adresse</label>
                <?php if (empty($offerAddresses)): ?>
                    <p class="field-hint">Keine Adresse vorhanden oder unvollständig. Bei Bedarf <a href="<?= $kundenlink ?>" class="link-primary">beim Kunden</a> ergänzen.</p>
                <?php else: ?>
                    <select id="addressId" class="input-primary" data-write="true" data-fun="selectAddress">
                        <?php foreach ($offerAddresses as $i => $r): ?>
                            <option value="<?= $i ?>" <?= $offer->getAddressId() == $i ? "selected" : "" ?>><?= $r ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="field col-span-full">
                <label class="field-label" for="contactId">Ansprechpartner</label>
                <?php if (empty($offerContacts)): ?>
                    <p class="field-hint">Keine Ansprechpartner vorhanden. Bei Bedarf <a href="<?= $kundenlink ?>" class="link-primary">beim Kunden</a> ergänzen.</p>
                <?php else: ?>
                    <select id="contactId" class="input-primary" data-write="true" data-fun="selectContact">
                        <option value="0">Kein Ansprechpartner</option>
                        <?php foreach ($offerContacts as $i => $r): ?>
                            <option value="<?= $i ?>" <?= $offer->getContactId() == $i ? "selected" : "" ?>><?= $r ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Angebotsdaten</h2>
            <span class="section-meta">erscheinen im PDF</span>
        </div>
        <div class="field-grid">
            <label class="field">
                <span class="field-label">Angebotsdatum</span>
                <input type="date" class="input-primary" value="<?= $offer->getOfferDate() ?>" data-field="offerDate" data-write="true" data-fun="setOfferData" required <?= $isFinal ? "disabled" : "" ?>>
            </label>
            <label class="field">
                <span class="field-label">Gültig bis</span>
                <input type="date" class="input-primary" value="<?= $validUntil ?? "" ?>" data-field="validUntil" data-write="true" data-fun="setOfferData" required <?= $isFinal ? "disabled" : "" ?>>
            </label>
            <label class="field">
                <span class="field-label">Leistungsdatum</span>
                <input type="date" class="input-primary" value="<?= $offer->getPerformanceDate() ?? "" ?>" data-field="performanceDate" data-write="true" data-fun="setOfferData" <?= $isFinal ? "disabled" : "" ?>>
                <span class="field-hint">Optional, leer lassen wenn noch offen.</span>
            </label>
            <label class="field">
                <span class="field-label">Anfrage-/Bestellnr. des Kunden</span>
                <input type="text" class="input-primary" maxlength="64" value="<?= htmlspecialchars($offer->getCustomerReference(), ENT_QUOTES) ?>" data-field="customerReference" data-write="true" data-fun="setOfferData" placeholder="z. B. Anfrage 2026-117" <?= $isFinal ? "disabled" : "" ?>>
                <span class="field-hint">Steht im PDF als „Ihre Referenz“.</span>
            </label>
        </div>
    </section>

    <section class="defCont" id="offerStatus">
        <div class="section-head">
            <h2 class="section-title">Status</h2>
            <span class="stamp <?= $stateStamps[$state] ?? "stamp-open" ?>"><?= $stateLabels[$state] ?? $state ?></span>
        </div>
        <ol class="grid grid-cols-4 gap-1 mb-4" aria-label="Fortschritt des Angebots">
            <?php foreach ($steps as $i => $step): ?>
                <?php $circle = $step["danger"] ? "bg-danger text-white border-danger" : ($step["done"] ? "bg-ok text-white border-ok" : "bg-sheet text-text-muted border-line"); ?>
                <li class="relative flex flex-col items-center gap-1 text-center">
                    <?php if ($i > 0): ?>
                        <span class="absolute top-3 right-1/2 w-full h-px -z-0 <?= $step["done"] ? "bg-ok" : "bg-line" ?>" aria-hidden="true"></span>
                    <?php endif; ?>
                    <span class="relative z-10 flex size-6 items-center justify-center rounded-full border text-xs font-semibold <?= $circle ?>" aria-hidden="true">
                        <?= $step["danger"] ? Icon::get("x", 12) : ($step["done"] ? Icon::get("check", 12) : $i + 1) ?>
                    </span>
                    <span class="text-xs leading-tight <?= $step["done"] ? "text-text" : "text-text-muted" ?>">
                        <?= $step["label"] ?><span class="sr-only"><?= $step["done"] ? " (erledigt)" : " (offen)" ?></span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ol>

        <?php if (!$isFinal): ?>
            <div class="flex flex-wrap items-center gap-2">
                <button class="btn-secondary btn-sm" data-fun="acceptOffer" data-binding="true"><?= Icon::get("clipboard-plus", 14) ?>Annehmen, Auftrag anlegen</button>
                <button class="btn-secondary btn-sm" data-fun="rejectOffer" data-binding="true"><?= Icon::get("x", 14) ?>Abgelehnt</button>
            </div>
        <?php elseif ($offer->getOrderId() > 0): ?>
            <p class="text-sm">Daraus angelegt: <a class="link-primary" href="<?= Link::getPageLink("auftrag") ?>?id=<?= $offer->getOrderId() ?>">Auftrag <?= $offer->getOrderId() ?></a></p>
        <?php else: ?>
            <p class="text-sm text-text-muted">Das Angebot ist abgeschlossen.</p>
        <?php endif; ?>

        <span class="group-label mt-4 mb-2">Verlauf</span>
        <?= $history ?>

        <?php if ($state !== "accepted"): ?>
            <div class="mt-4 pt-3 border-t border-line-soft flex justify-end">
                <button class="btn-danger btn-sm" data-fun="deleteOffer" data-binding="true"><?= Icon::get("trash", 14) ?>Angebot löschen</button>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2">
    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Texte</h2>
            <span class="section-meta">angehakt = im Angebot</span>
        </div>
        <?php if (empty($offer->getTexts())): ?>
            <p class="text-sm text-text-muted mb-2">Es gibt noch keine vordefinierten Texte. Eigene Texte lassen sich unten hinzufügen, feste Textbausteine (Art „offer_default_text“) in den Einstellungen unter „PDF-Texte“.</p>
        <?php else: ?>
            <p class="field-hint mb-2">Anklicken, um einen Text ins Angebot zu übernehmen oder wieder zu entfernen. Die Reihenfolge lässt sich unter „Reihenfolge und Varianten“ ändern.</p>
        <?php endif; ?>
        <div class="defaultOfferTexts flex flex-col gap-2 max-h-96 overflow-y-auto pr-1">
            <?php foreach ($offer->getTexts() as $text): ?>
                <div class="offerTexts choice-card" role="button" tabindex="0" aria-pressed="<?= $text["active"] == 1 ? "true" : "false" ?>" data-binding="true" data-fun="toggleText" data-active="<?= $text["active"] ?>" data-id="<?= $text["id"] ?>">
                    <span class="choice-mark" aria-hidden="true"><?= Icon::get("check", 12) ?></span>
                    <p class="max-h-20 overflow-auto flex-auto text-sm"><?= $text["text"] ?></p>
                    <?php if ($text["id"] != 0) : ?>
                        <div class="flex items-center gap-0.5">
                            <button type="button" class="btn-ghost btn-icon btn-sm" data-id="<?= $text["id"] ?>" data-binding="true" data-fun="editText" title="Text bearbeiten" aria-label="Text bearbeiten"><?= Icon::get("pencil") ?></button>
                            <button type="button" class="btn-ghost btn-icon btn-sm text-danger" data-id="<?= $text["id"] ?>" data-binding="true" data-fun="deleteText" title="Text löschen" aria-label="Text löschen"><?= Icon::get("trash") ?></button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="flex gap-2 mt-3">
            <input id="newOfferText" class="input-primary flex-1" placeholder="Eigener Text für dieses Angebot" aria-label="Neuer Text">
            <button data-binding="true" data-fun="addText" class="btn-secondary"><?= Icon::get("plus", 14) ?>Hinzufügen</button>
        </div>
    </section>

    <section class="defCont" id="offerGroups">
        <div class="section-head">
            <h2 class="section-title">Varianten</h2>
            <span class="section-meta">optional</span>
        </div>
        <p class="field-hint mb-2">Mit Varianten bekommt der Kunde mehrere Alternativen in einem Angebot, jede mit eigener Summe. Posten werden einer Variante über „Reihenfolge und Varianten“ zugeordnet. Posten ohne Variante gelten für alle Varianten.</p>
        <div class="offerGroupList flex flex-col gap-2">
            <?php foreach ($offerGroups as $group): ?>
                <div class="flex gap-2" data-id="<?= $group["id"] ?>">
                    <input class="input-primary flex-1" value="<?= htmlspecialchars($group["title"], ENT_QUOTES) ?>" aria-label="Name der Variante" data-id="<?= $group["id"] ?>" data-write="true" data-fun="renameGroup" <?= $isFinal ? "disabled" : "" ?>>
                    <?php if (!$isFinal): ?>
                        <button type="button" class="btn-ghost btn-icon text-danger" data-id="<?= $group["id"] ?>" data-binding="true" data-fun="deleteGroup" title="Variante löschen" aria-label="Variante löschen"><?= Icon::get("trash") ?></button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (!$isFinal): ?>
            <div class="flex gap-2 mt-3">
                <input id="newOfferGroup" class="input-primary flex-1" placeholder="z. B. Variante A: Folie matt" aria-label="Neue Variante">
                <button data-binding="true" data-fun="addGroup" class="btn-secondary"><?= Icon::get("plus", 14) ?>Variante hinzufügen</button>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="defCont">
    <div class="section-head">
        <h2 class="section-title">Posten</h2>
        <?php if (!$isFinal): ?>
            <button class="btn-secondary btn-sm" data-fun="changeItemsOrder" data-binding="true"><?= Icon::get("arrow-down-up", 14) ?>Reihenfolge und Varianten</button>
        <?php endif; ?>
    </div>
    <?= \Src\Classes\Controller\TemplateController::getTemplate("invoiceItems", [
        "services" => $services,
        "itemsType" => "offer",
        "readonly" => $isFinal,
    ]); ?>

    <span class="group-label mt-6 mb-2">Übersicht</span>
    <div id="offerSummary">
        <?= \Src\Classes\Controller\TemplateController::getTemplate("offerSummary", [
            "totals" => $offer->getTotals(),
        ]); ?>
    </div>
</section>

<section class="defCont">
    <div class="section-head">
        <h2 class="section-title">Vorschau</h2>
        <span class="section-meta">aktualisiert sich nach jeder Änderung</span>
    </div>
    <iframe id="offerPDFPreview" loading="lazy" class="w-full h-lvh bg-sheet border border-line-soft rounded-control" title="Angebot als PDF" src="/api/v1/order/offer/<?= $offer->getId() ?>/pdf?customerId=<?= $customerId ?>"></iframe>
</section>
