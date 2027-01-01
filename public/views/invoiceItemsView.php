<?php

use Src\Classes\Controller\TemplateController;
use Src\Classes\Project\Icon;
use Src\Classes\Project\Settings;

/** @var array<int, array<string, mixed>> $services */
/** @var string|null $itemsType "order" oder "offer" */
/** @var bool|null $readonly Posten nur anzeigen (abgeschlossenes Angebot) */
/** @var int|null $lockedInvoiceNumber Nummer der ausgestellten Rechnung des Auftrags (0 = keine), siehe InvoicedItemsLock */

$itemsType = $itemsType ?? "order";
$isOffer = $itemsType === "offer";
$readonly = $readonly ?? false;
$lockedInvoiceNumber = $isOffer ? 0 : (int) ($lockedInvoiceNumber ?? 0);

?>
<div id="auftragsPostenTable" class="mt-2" data-readonly="<?= $readonly ? "true" : "false" ?>" data-invoice-locked="<?= $lockedInvoiceNumber > 0 ? "true" : "false" ?>"></div>
<?php if ($lockedInvoiceNumber > 0): ?>
    <div class="note note-warn mt-3" id="invoiceLockHint">
        <p class="note-head"><?= Icon::get("lock", 14) ?>Rechnung Nr. <?= $lockedInvoiceNumber ?> ist ausgestellt</p>
        <p>Posten auf der Rechnung lassen sich nicht mehr ändern, löschen oder verschieben. Neue Posten gehen nur noch intern (nicht auf die Rechnung). Für Korrekturen eine Gutschrift erstellen oder die Rechnung stornieren.</p>
    </div>
<?php endif; ?>
<?php if ($readonly): ?>
    <p class="mt-3 text-sm text-text-muted">Das Angebot ist abgeschlossen, die Posten lassen sich nicht mehr ändern.</p>
<?php else: ?>
<div class="mt-3">
    <button class="btn-secondary" data-binding="true" data-fun="showItemsMenu" id="showItemsMenu"><?= Icon::get("plus", 14) ?>Posten hinzufügen</button>
</div>
<?php endif; ?>

<div id="showPostenAdd" class="sheet mt-3 hidden" role="region" aria-labelledby="itemFormTitle">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h3 id="itemFormTitle" class="font-semibold">Neuer Posten</h3>
        <div class="btn-group" role="tablist" aria-label="Art des Postens">
            <button type="button" role="tab" class="is-active inline-flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed" aria-selected="true" aria-controls="time" data-item-tab="time"><?= Icon::get("clock", 14) ?>Zeit</button>
            <button type="button" role="tab" class="inline-flex items-center gap-1.5 disabled:opacity-40 disabled:cursor-not-allowed" aria-selected="false" aria-controls="service" data-item-tab="service"><?= Icon::get("package", 14) ?>Leistung</button>
        </div>
    </div>

    <div id="time" role="tabpanel" data-item-panel class="field-grid">
        <label class="field">
            <span class="field-label">Zeit in Minuten</span>
            <input class="input-primary read-only:bg-sheet read-only:text-text-muted" id="timeInput" type="number" min="0">
            <span class="field-hint hidden" id="timeInputHint">Summe der Zeiträume</span>
        </label>
        <label class="field">
            <span class="field-label">Stundenlohn (€)</span>
            <input class="input-primary" id="wage" type="number" min="0" step="0.01" value="<?= Settings::get("invoice.defaultWage") ?>">
            <span class="field-hint is-error hidden" id="wageError">Bitte einen Stundenlohn angeben.</span>
        </label>
        <label class="field col-span-full">
            <span class="field-label">Beschreibung</span>
            <textarea id="timeDescription" class="input-primary" rows="2"></textarea>
        </label>
        <details class="group col-span-full" id="timePeriods">
            <summary class="disclosure list-none [&::-webkit-details-marker]:hidden">
                <span>Zeiträume erfassen <span class="section-meta font-normal" id="timePeriodsCount"></span></span>
                <span class="transition-transform group-open:rotate-180"><?= Icon::get("chevron-down") ?></span>
            </summary>
            <p class="field-hint mt-2">Sobald Zeiträume erfasst sind, wird die Zeit daraus berechnet.</p>
            <div id="extendedTimeInput"></div>
            <button type="button" class="btn-secondary btn-sm mt-2" data-binding="true" data-fun="createTimeInputRow"><?= Icon::get("plus", 14) ?>Zeitraum hinzufügen</button>
        </details>
    </div>

    <div id="service" role="tabpanel" data-item-panel class="field-grid hidden">
        <label class="field col-span-full sm:col-span-1">
            <span class="field-label">Leistung</span>
            <select class="input-primary" id="selectLeistung" data-binding="true" data-fun="selectLeistung">
                <?php foreach ($services as $service): ?>
                    <option value="<?= $service['Nummer'] ?>" data-surcharge="<?= $service['Aufschlag'] ?>"><?= $service['Bezeichnung'] ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="field">
            <span class="field-label">Menge <span class="font-normal text-text-muted" id="showMeh"></span></span>
            <input class="input-primary" id="anz" type="number" step="any" value="1">
        </label>
        <label class="field">
            <span class="field-label">Einheit</span>
            <input list="units" name="units" id="meh" class="input-primary" placeholder="Auswählen oder eingeben" data-fun="changeMeh" data-write="true" type="text" maxlength="9">
            <datalist id="units">
                <option value="Stück">
                <option value="m²">
                <option value="Meter">
                <option value="Stunden">
                <option value="lfm">
            </datalist>
        </label>
        <label class="field col-span-full">
            <span class="field-label">Beschreibung</span>
            <textarea id="bes" class="input-primary" rows="2"></textarea>
        </label>
        <label class="field">
            <span class="field-label">Einkaufspreis (€)</span>
            <input class="input-primary" type="number" step="0.01" id="ekp" value="0">
        </label>
        <div class="field">
            <span class="field-label">Aufschlag der Leistung</span>
            <div class="flex items-center gap-2">
                <span class="text-sm tabular-nums whitespace-nowrap"><span id="surcharge">0</span> %</span>
                <button type="button" class="btn-secondary btn-sm" data-binding="true" data-fun="calculatePrice" title="Verkaufspreis aus Einkaufspreis und Aufschlag berechnen"><?= Icon::get("calculator", 14) ?>VK berechnen</button>
            </div>
        </div>
        <label class="field">
            <span class="field-label">Verkaufspreis (€)</span>
            <input class="input-primary" type="number" step="0.01" id="pre" value="0">
        </label>
    </div>

    <div class="field-grid items-end mt-4 pt-4 border-t border-line-soft">
        <?php if ($isOffer): ?>
            <label class="field hidden" id="itemGroupField">
                <span class="field-label">Variante</span>
                <select class="input-primary" id="itemGroup">
                    <option value="0">Alle Varianten</option>
                </select>
            </label>
        <?php endif; ?>
        <label class="field">
            <span class="field-label">Rabatt (%)</span>
            <input type="number" min="0" max="100" value="0" class="input-primary" id="getDiscount">
        </label>
        <div class="flex flex-col gap-2 pb-1">
            <?= TemplateController::getTemplate("inputSwitch", [
                "id" => "isFree",
                "name" => "Ohne Berechnung",
            ]); ?>
            <?php if (!$isOffer): ?>
                <?= TemplateController::getTemplate("inputSwitch", [
                    "id" => "addToInvoice",
                    "name" => "Auf die Rechnung übernehmen",
                    "disabled" => $lockedInvoiceNumber > 0,
                ]); ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-3 mt-4">
        <p class="mr-auto text-sm text-text-muted">Summe netto <strong class="text-text tabular-nums ml-1" id="itemSum">0,00 €</strong></p>
        <button type="button" class="btn-secondary" data-binding="true" data-fun="showItemsMenu">Abbrechen</button>
        <button type="button" class="btn-primary" data-binding="true" data-fun="addItem" id="addItem"><?= Icon::get("plus", 14) ?>Hinzufügen</button>
        <button type="button" class="btn-primary hidden" data-binding="true" data-fun="saveEdit" id="saveItem"><?= Icon::get("check", 14) ?>Speichern</button>
    </div>
</div>

<template id="templateTimeInput">
    <div class="timeInputWrapper flex flex-wrap items-center gap-2 my-2 text-sm">
        <input class="timeInput input-primary w-28" type="time" min="05:00" max="23:00" aria-label="Von">
        <span class="text-text-muted">bis</span>
        <input class="timeInput input-primary w-28" type="time" min="05:00" max="23:00" aria-label="Bis">
        <span class="text-text-muted">am</span>
        <input class="dateInput input-primary w-40" type="date" aria-label="Datum">
        <button type="button" class="btn-ghost btn-icon btn-sm text-danger" data-remove-time-row title="Zeitraum entfernen" aria-label="Zeitraum entfernen"><?= Icon::get("x") ?></button>
    </div>
</template>
