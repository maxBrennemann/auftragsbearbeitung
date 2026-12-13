<?php

use Src\Classes\Project\Icon;

/*
  Datei-Zelle (Auftrag::getFiles): Vorschaubild bzw. Datei-Symbol links, Name als Link rechts daneben.
  p-0 und h-auto überschreiben die Zellen-Link-Regel aus table.css (td a: display block, padding).
  Klick aufs Bild öffnet die Vorschau (imagePreview.ts), Klick auf den Namen die Datei in neuem Tab.
*/
$name = htmlspecialchars($f["name"], ENT_QUOTES);
$link = htmlspecialchars($f["link"], ENT_QUOTES);

?>
<div class="flex items-center gap-3 min-w-0">
    <?php if ($f["type"] == "image") : ?>
        <img src="<?= $link ?>" alt="<?= $name ?>" data-image-id="<?= htmlspecialchars($f["file"], ENT_QUOTES) ?>" loading="lazy" class="flex-none size-11 object-cover rounded-control border border-line-soft bg-[#f6f7f8]" title="Klicken für Vorschau">
    <?php else : ?>
        <span class="flex-none grid place-items-center size-11 rounded-control border border-line-soft bg-[#f6f7f8] text-text-muted" aria-hidden="true">
            <?= Icon::get("file-text", 20) ?>
        </span>
    <?php endif; ?>
    <a target="_blank" rel="noopener noreferrer" href="<?= $link ?>" class="p-0 h-auto min-w-0 hover:underline hover:underline-offset-2" title="In neuem Tab öffnen">
        <span class="[overflow-wrap:anywhere]"><?= $name ?></span><span class="whitespace-nowrap">&#8288;<?= Icon::get("external-link", 14, ["inline-block", "ml-1", "align-[-0.1em]", "text-text-muted"]) ?></span>
    </a>
</div>
