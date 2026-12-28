<?php

/*
  Summenübersicht unter den Posten eines Angebots, gleiche Rechnung wie im PDF.
  Ohne Varianten: Netto, MwSt. und Angebotssumme. Mit Varianten: eine Zeile je Variante,
  jeweils inklusive der gemeinsamen Posten.
*/

/** @var array{shared: float, vatRate: float, groups: array<int, array{title: string, net: float}>} $totals */

$format = fn(float $value): string => number_format($value, 2, ",", ".") . " €";
$rate = $totals["vatRate"];
$vatLabel = $rate === 0.0 ? "MwSt. 0 %" : sprintf("%.0f %% MwSt.", $rate * 100);

?>
<?php if (empty($totals["groups"])): ?>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="kpi">
            <span class="kpi-label">Netto</span>
            <span class="kpi-value"><?= $format($totals["shared"]) ?></span>
        </div>
        <div class="kpi">
            <span class="kpi-label"><?= $vatLabel ?></span>
            <span class="kpi-value"><?= $format($totals["shared"] * $rate) ?></span>
        </div>
        <div class="kpi kpi-main">
            <span class="kpi-label">Angebotssumme</span>
            <span class="kpi-value"><?= $format($totals["shared"] * (1 + $rate)) ?></span>
        </div>
    </div>
<?php else: ?>
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr>
                    <th>Variante</th>
                    <th class="text-right">Netto</th>
                    <th class="text-right"><?= $vatLabel ?></th>
                    <th class="text-right">Angebotssumme</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($totals["groups"] as $group): ?>
                    <?php $net = $totals["shared"] + $group["net"]; ?>
                    <tr>
                        <td class="font-semibold"><?= htmlspecialchars($group["title"]) ?></td>
                        <td class="text-right tabular-nums"><?= $format($net) ?></td>
                        <td class="text-right tabular-nums"><?= $format($net * $rate) ?></td>
                        <td class="text-right tabular-nums text-lg font-bold text-ink"><?= $format($net * (1 + $rate)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totals["shared"] > 0): ?>
        <p class="field-hint mt-2">Die Summen enthalten jeweils die gemeinsamen Posten (<?= $format($totals["shared"]) ?> netto).</p>
    <?php endif; ?>
<?php endif; ?>
