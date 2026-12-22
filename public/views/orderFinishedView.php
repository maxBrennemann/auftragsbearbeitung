<?php

use Src\Classes\Controller\TemplateController;
use Src\Classes\Link;
use Src\Classes\Project\CreditNote;
use Src\Classes\Project\Icon;

$invoiceLink = Link::getResourcesShortLink("Rechnung_" . $auftrag->getInvoiceNumber() . ".pdf", "pdf");

$creditNotes = array_filter(
    CreditNote::getForInvoice($auftrag->getInvoiceId()),
    fn($creditNote) => $creditNote["type"] === CreditNote::TYPE_CREDIT
);
$creditedNet = array_sum(array_map(fn($creditNote) => (float) $creditNote["net_amount"], $creditNotes));

$paymentTypes = [
    "ueberweisung" => "Überweisung",
    "bar" => "Bar",
    "paypal" => "PayPal",
    "kreditkarte" => "Kreditkarte",
    "amazonpay" => "AmazonPay",
    "weiteres" => "Weiteres",
];

?>
<div class="col-span-6">
    <div class="hidden note note-danger m-2.5 flex-col items-start" id="showMissingFileWarning">
        <p class="note-head"><?= Icon::get("triangle-exclamation-point", 14) ?>Datei fehlt</p>
        <p>Die PDF-Datei dieser Rechnung wurde nicht gefunden. Sie kann aus den gespeicherten Daten neu erstellt werden.</p>
        <button data-fun="recreateInvoice" data-binding="true" class="btn-secondary mt-2"><?= Icon::get("refresh-cw", 14) ?>Neu erstellen</button>
    </div>

    <section class="defCont" id="orderFinished">
        <div class="section-head">
            <h2 class="section-title flex items-center gap-2">Auftrag abgeschlossen <span class="stamp stamp-ok">Abgerechnet</span></h2>
        </div>
        <p>Auftrag <?= $auftrag->getAuftragsnummer() ?> ist abgerechnet mit Rechnung Nr. <span id="rechnungsnummer" class="font-semibold"><?= $auftrag->getInvoiceNumber() ?></span>.</p>
        <div class="flex flex-wrap items-center gap-2 mt-3">
            <button class="btn-secondary" data-fun="showAuftrag" data-binding="true"><?= Icon::get("eye", 14) ?>Auftrag anzeigen</button>
            <a class="btn-secondary" href="<?= $invoiceLink ?>" target="_blank"><?= Icon::get("file-text", 14) ?>Rechnung als PDF</a>
        </div>
    </section>

    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Zahlung</h2>
        </div>
        <div id="orderPaymentState">
            <?php if (!$auftrag->isPaid()): ?>
                <p class="mb-3"><span class="stamp stamp-warn">Unbezahlt</span> Die Rechnung wurde noch nicht beglichen.</p>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="field">
                        <span class="field-label">Bezahlt am</span>
                        <input type="date" id="inputPayDate" class="input-primary" value="<?= date("Y-m-d") ?>">
                    </label>
                    <label class="field">
                        <span class="field-label">Zahlungsart</span>
                        <select id="paymentType" class="input-primary">
                            <?php foreach ($paymentTypes as $value => $label): ?>
                                <option value="<?= $value ?>"><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button class="btn-primary" data-binding="true" data-fun="setPayed"><?= Icon::get("check", 14) ?>Als bezahlt markieren</button>
                </div>
            <?php else: ?>
                <p><span class="stamp stamp-ok">Bezahlt</span> Die Rechnung wurde am <span class="info-badge"><?= $auftrag->getPaymentDate() ?></span> per <span class="info-badge"><?= $paymentTypes[$auftrag->getPaymentType()] ?? $auftrag->getPaymentType() ?></span> bezahlt.</p>
                <button class="btn-secondary mt-3" data-binding="true" data-fun="setUnpaid">Als unbezahlt markieren</button>
            <?php endif; ?>
        </div>
    </section>

    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Gutschriften</h2>
            <?php if (!empty($creditNotes)): ?>
                <span class="section-meta">Summe <?= number_format($creditedNet, 2, ',', '.') ?> € netto</span>
            <?php endif; ?>
        </div>
        <?php if (empty($creditNotes)): ?>
            <p class="text-sm text-text-muted">Zu dieser Rechnung gibt es noch keine Gutschrift.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr>
                            <th>Nr.</th>
                            <th>Datum</th>
                            <th>Grund</th>
                            <th class="text-right">Betrag (netto)</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($creditNotes as $creditNote): ?>
                            <tr>
                                <td><?= (int) $creditNote["credit_number"] ?></td>
                                <td><?= date("d.m.Y", strtotime($creditNote["creation_date"])) ?></td>
                                <td><?= htmlspecialchars($creditNote["reason"]) ?></td>
                                <td class="text-right whitespace-nowrap tabular-nums">-<?= number_format((float) $creditNote["net_amount"], 2, ',', '.') ?> €</td>
                                <td class="text-right whitespace-nowrap">
                                    <a class="btn-ghost btn-icon btn-sm" href="<?= CreditNote::getPdfLink((int) $creditNote["credit_number"]) ?>" target="_blank" title="PDF öffnen" aria-label="PDF öffnen"><?= Icon::get("file-text") ?></a>
                                    <button class="btn-ghost btn-icon btn-sm" data-binding="true" data-fun="sendCreditNote" data-id="<?= (int) $creditNote["id"] ?>" title="Per E-Mail senden" aria-label="Per E-Mail senden"><?= Icon::get("mail") ?></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <span class="group-label mt-5 mb-2">Neue Gutschrift</span>
        <div class="flex flex-wrap items-end gap-3">
            <label class="field w-40">
                <span class="field-label">Betrag (netto, €)</span>
                <input type="number" min="0.01" step="0.01" id="creditNoteAmount" class="input-primary">
            </label>
            <label class="field flex-1 min-w-64">
                <span class="field-label">Grund (erscheint auf der Gutschrift)</span>
                <input type="text" maxlength="255" id="creditNoteReason" class="input-primary" placeholder="z. B. Preisnachlass wie vereinbart">
            </label>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
            <?= TemplateController::getTemplate("inputSwitch", [
                "id" => "creditNoteSendMail",
                "name" => "Per E-Mail an den Kunden senden",
            ]); ?>
            <button class="btn-primary" data-binding="true" data-fun="createCreditNote"><?= Icon::get("plus", 14) ?>Gutschrift erstellen</button>
        </div>
        <p class="field-hint mt-2">Die Rechnung selbst bleibt unverändert. Die Gutschrift erhält eine eigene Nummer aus dem Rechnungsnummernkreis und kann danach nicht mehr geändert werden.</p>
    </section>

    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Rechnung stornieren</h2>
        </div>
        <p class="text-sm">Ist die Rechnung fehlerhaft, wird sie mit einer Stornorechnung aufgehoben. Die Rechnung selbst bleibt erhalten, der Auftrag wird wieder freigegeben und kann danach neu abgerechnet werden. Für einen reinen Preisnachlass genügt eine Gutschrift.</p>
        <label class="field mt-3">
            <span class="field-label">Grund (erscheint auf der Stornorechnung)</span>
            <input type="text" maxlength="255" id="cancelInvoiceReason" class="input-primary" placeholder="z. B. Falsche Rechnungsadresse">
        </label>
        <div class="flex flex-wrap items-center justify-between gap-3 mt-3">
            <?= TemplateController::getTemplate("inputSwitch", [
                "id" => "cancelInvoiceSendMail",
                "name" => "Per E-Mail an den Kunden senden",
            ]); ?>
            <button class="btn-danger" data-binding="true" data-fun="cancelInvoice"><?= Icon::get("ban", 14) ?>Rechnung stornieren</button>
        </div>
    </section>

    <?= TemplateController::getTemplate("cancelledInvoices", ["orderId" => $auftrag->getAuftragsnummer()]) ?>

    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Rechnung</h2>
        </div>
        <embed type="application/pdf" src="<?= $invoiceLink ?>" class="w-full h-[800px] border border-line-soft rounded-control bg-sheet" id="invoiceEmbed">
    </section>
</div>
