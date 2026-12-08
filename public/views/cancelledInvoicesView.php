<?php

use Src\Classes\Link;
use Src\Classes\Project\CreditNote;
use Src\Classes\Project\Invoice;

$cancelledInvoices = Invoice::getCancelledForOrder((int) $orderId);

?>
<?php if (!empty($cancelledInvoices)): ?>
    <section class="defCont">
        <div class="section-head">
            <h2 class="section-title">Stornierte Rechnungen</h2>
            <span class="section-meta">zu diesem Auftrag</span>
        </div>
        <ul class="flex flex-col gap-2">
            <?php foreach ($cancelledInvoices as $cancelled): ?>
                <li class="sheet text-sm">
                    <p class="flex flex-wrap items-center gap-2">
                        <span class="stamp stamp-danger">Storniert</span>
                        <span class="font-semibold">Rechnung Nr. <?= (int) $cancelled["invoice_number"] ?></span>
                        <span class="text-text-muted">vom <?= $cancelled["invoice_date"] ?></span>
                        <a class="link-primary" href="<?= Link::getResourcesShortLink("Rechnung_" . (int) $cancelled["invoice_number"] . ".pdf", "pdf") ?>" target="_blank">PDF</a>
                    </p>
                    <?php if ($cancelled["cancellation_number"] !== null): ?>
                        <p class="mt-1">
                            Storniert am <?= $cancelled["cancellation_date"] ?> mit Stornorechnung Nr. <?= (int) $cancelled["cancellation_number"] ?>
                            (<a class="link-primary" href="<?= CreditNote::getPdfLink((int) $cancelled["cancellation_number"], CreditNote::TYPE_CANCELLATION) ?>" target="_blank">PDF</a>)
                        </p>
                        <?php if ((string) $cancelled["reason"] !== ""): ?>
                            <p class="text-text-muted mt-0.5">Grund: <?= htmlspecialchars((string) $cancelled["reason"]) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
