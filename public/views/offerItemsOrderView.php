<?php

use Src\Classes\Project\Icon;

/** @var array<int, array<string, mixed>> $items */
/** @var array<int, array{id: int, title: string}> $groups */

$typeLabels = [
    "item" => "Posten",
    "text" => "Text",
];

?>
<div class="min-w-[min(36rem,90vw)]">
    <h3 class="font-semibold">Reihenfolge und Varianten</h3>
    <p class="text-xs text-text-muted">
        Einträge verschieben, um die Reihenfolge im Angebot festzulegen.
        <?php if (!empty($groups)): ?>
            Posten ohne Variante gelten für alle Varianten. Posten einer Variante stehen im Angebot unter ihrer Variante.
        <?php endif; ?>
    </p>

    <div class="invoiceItemsGroup offerItemsGroup mt-2">
        <?php foreach ($items as $item): ?>
            <?php $isGroup = $item["type"] === "group"; ?>
            <div data-id="<?= $item["id"] ?>" data-type="<?= $item["type"] ?>" data-group="<?= (int) ($item["group"] ?? 0) ?>"
                class="flex items-center gap-2 my-1.5 px-2 py-1.5 rounded-control <?= $isGroup ? "bg-ink text-white font-semibold mt-3" : "bg-sheet border border-line-soft" ?> <?= !$isGroup && ($item["group"] ?? 0) > 0 ? "ml-6" : "" ?>">
                <span class="drag-handle cursor-move shrink-0 opacity-60" title="Verschieben"><?= Icon::get("grip-vertical", 14) ?></span>
                <?php if ($isGroup): ?>
                    <p class="flex-1"><?= htmlspecialchars((string) $item["content"]) ?></p>
                <?php else: ?>
                    <span class="stamp stamp-muted shrink-0"><?= $typeLabels[$item["type"]] ?? $item["type"] ?></span>
                    <p class="flex-1 text-sm truncate"><?= strip_tags((string) $item["content"]) ?></p>
                    <?php if ($item["type"] === "item" && !empty($groups)): ?>
                        <select class="input-primary w-40 shrink-0 offerItemGroupSelect" aria-label="Variante">
                            <option value="0">Alle Varianten</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= $group["id"] ?>" <?= ($item["group"] ?? 0) === $group["id"] ? "selected" : "" ?>><?= htmlspecialchars($group["title"]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>
