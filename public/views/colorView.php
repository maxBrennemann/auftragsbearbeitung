<?php

use Src\Classes\Project\Icon;

/**
 * Farbliste. Ohne $selectable: Farben eines Auftrags mit „Entfernen“.
 * Mit $selectable: Auswahl „Aus Bestand“, Karten per aria-pressed an-/abwählbar (colorManager.ts).
 *
 * @var array<int, array<string, mixed>> $colors
 * @var bool|null $selectable
 */

$selectable = $selectable ?? false;

?>
<?php if (empty($colors)): ?>
    <p class="text-sm text-text-muted"><?= $selectable ? "Es sind noch keine Farben angelegt." : "Noch keine Farben zugeordnet." ?></p>
<?php else: ?>
    <ul class="@container flex flex-col gap-1.5">
        <?php foreach ($colors as $color): ?>
            <?php
            $hex = preg_match('/^[0-9a-fA-F]{3,8}$/', (string) $color['hex_value']) ? $color['hex_value'] : "ffffff";
            $details = trim(htmlspecialchars((string) $color['short_name']) . " " . htmlspecialchars((string) $color['producer']));
            ?>
            <?php if ($selectable): ?>
                <li class="singleColorContainer choice-card items-center" role="button" tabindex="0" aria-pressed="false" data-color-id="<?= (int) $color['id'] ?>">
                    <span class="choice-mark" aria-hidden="true"><?= Icon::get("check", 12) ?></span>
                    <span class="size-5 shrink-0 rounded-[4px] border border-black/10" style="background-color: #<?= $hex ?>" aria-hidden="true"></span>
                    <span class="flex-1 min-w-0 text-sm"><span class="font-semibold"><?= htmlspecialchars((string) $color['color_name']) ?></span> <span class="text-text-muted"><?= $details ?></span></span>
                </li>
            <?php else: ?>
                <?php /* schmale Spalte im Auftrag: Farbfeld und Entfernen oben, Name darunter; ab 13rem in einer Zeile */ ?>
                <li class="singleColorContainer grid grid-cols-[auto_1fr_auto] items-center gap-x-2.5 gap-y-1 pl-2.5 pr-1 py-1.5 bg-white border border-line-soft rounded-control" data-color-id="<?= (int) $color['id'] ?>">
                    <span class="col-start-1 row-start-1 size-5 rounded-[4px] border border-black/10" style="background-color: #<?= $hex ?>" aria-hidden="true"></span>
                    <span class="col-span-3 row-start-2 pr-1.5 @[13rem]:col-span-1 @[13rem]:col-start-2 @[13rem]:row-start-1 @[13rem]:pr-0 min-w-0 text-sm leading-tight">
                        <span class="block font-semibold break-words"><?= htmlspecialchars((string) $color['color_name']) ?></span>
                        <?php if ($details !== ""): ?>
                            <span class="block text-xs text-text-muted break-words"><?= $details ?></span>
                        <?php endif; ?>
                    </span>
                    <button type="button" class="col-start-3 row-start-1 btn-ghost btn-icon btn-sm text-danger" data-color-id="<?= (int) $color['id'] ?>" data-fun="removeColor" data-binding="true" title="Farbe vom Auftrag entfernen" aria-label="Farbe vom Auftrag entfernen"><?= Icon::get("link-off") ?></button>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
