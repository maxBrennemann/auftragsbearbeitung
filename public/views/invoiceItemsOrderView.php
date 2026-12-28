<?php

/** @var array<int, array<string, mixed>> $items */

/* das Leistungsdatum (id < 0) steht im PDF immer am Ende und ist deshalb nicht verschiebbar */
$sortable = array_values(array_filter($items, fn($item) => (int) $item["id"] >= 0));
$fixed = array_values(array_filter($items, fn($item) => (int) $item["id"] < 0));

?>
<div>
    <h3 class="font-semibold">Rechnungsposten Reihenfolge</h3>
    <p class="text-xs">Um die Reihenfolge festzulegen, einzelne Posten einfach verschieben.</p>

    <div class="invoiceItemsGroup">
        <?php
        $count = 1;
        $max = count($sortable);
        foreach ($sortable as $item) : ?>
            <div data-id="<?= $item["id"] ?>" data-type="<?= $item["type"] ?>" class="flex my-2 px-2 bg-slate-50 rounded-sm cursor-move">
                <div><input type="number" value="<?= $count++ ?>" class="input-primary w-16" min="1" max="<?= $max ?>" disabled></div>
                <div class="flex-1 ml-2 flex items-center">
                    <p><?= $item["content"] ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php foreach ($fixed as $item) : ?>
        <div class="flex my-2 px-2 rounded-sm text-text-muted" title="Steht immer am Ende der Rechnung">
            <div class="w-16"></div>
            <div class="flex-1 ml-2 flex items-center">
                <p><?= $item["content"] ?> <span class="text-xs">(immer am Ende)</span></p>
            </div>
        </div>
    <?php endforeach; ?>
</div>
