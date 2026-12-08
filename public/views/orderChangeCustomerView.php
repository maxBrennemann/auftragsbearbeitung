<?php

use Src\Classes\Controller\TemplateController;

$customers = [];

?>

<div>
    <h3 class="font-semibold">Neuen Kunden wählen</h3>
    <p class="field-hint">Über die Suche den Kunden finden, dem der Auftrag gehören soll.</p>

    <div class="mt-3">
        <div class="[&_.searchContainer]:w-full">
            <?= TemplateController::getTemplate("search", [
                "searchId" => "searchCustomers",
                "placeHolder" => "Kundennummer oder Name eingeben",
            ]); ?>
        </div>
        <div class="grid gap-4 items-stretch grid-cols-[repeat(auto-fit,minmax(18rem,1fr))] w-full py-4 flex-1 min-h-0 overflow-y-auto max-h-[60vh]" id="customerResultBox">
            <?php foreach ($customers as $customer) : ?>
                <?= TemplateController::getTemplate("customerCardTemplate", [
                    "customer" => $customer,
                ]); ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>