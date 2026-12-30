<?php

use Src\Classes\Link;
use Src\Classes\Project\Angebot;
use Src\Classes\Project\Icon;

$openOffers = Angebot::getOpenOffers();

?>
<section class="defCont" id="newOffer">
	<div class="section-head">
		<h2 class="section-title">Neues Angebot</h2>
		<a class="link-primary text-sm" href="<?= Link::getPageLink("neuer-kunde") ?>">Neuen Kunden anlegen</a>
	</div>
	<div class="flex flex-wrap items-end gap-3">
		<label class="field">
			<span class="field-label">Kundennummer</span>
			<input type="number" id="kdnr" class="autosubmit input-primary" min="1" autofocus data-btnid="1">
		</label>
		<button data-binding="true" data-fun="newOffer" id="autosubmit_1" class="btn-primary"><?= Icon::get("file-plus") ?>Angebot anlegen</button>
	</div>
</section>

<section class="defCont" id="listOpenOffers">
	<div class="section-head">
		<h2 class="section-title">Offene Angebote</h2>
		<span class="section-meta"><?= count($openOffers) == 1 ? "1 Angebot" : count($openOffers) . " Angebote" ?></span>
	</div>
	<?php if (empty($openOffers)): ?>
		<p class="text-sm text-text-muted">Es gibt keine offenen Angebote.</p>
	<?php else: ?>
		<div class="overflow-x-auto">
			<table class="w-full">
				<thead>
					<tr>
						<th>Angebot</th>
						<th>Kunde</th>
						<th>Referenz des Kunden</th>
						<th>Datum</th>
						<th>Gültig bis</th>
						<th class="text-right">Posten</th>
					</tr>
				</thead>
				<tbody id="angebotList">
					<?php foreach ($openOffers as $offer): ?>
						<?php
						$validUntil = $offer["valid_until"] !== null ? strtotime($offer["valid_until"]) : false;
						$isExpired = $validUntil !== false && $validUntil < strtotime("today");
						$customerName = trim((string) $offer["name"]);
						?>
						<tr class="cursor-pointer" data-binding="true" data-fun="loadOffer" data-id="<?= $offer["id"] ?>" title="Angebot öffnen">
							<td>
								<?php if ((int) $offer["offer_number"] > 0): ?>
									<span class="font-semibold text-ink">Nr. <?= $offer["offer_number"] ?></span>
								<?php else: ?>
									<span class="stamp stamp-muted">Entwurf</span>
								<?php endif; ?>
								<span class="block text-xs text-text-muted">#<?= $offer["id"] ?></span>
							</td>
							<td>
								<span class="font-semibold"><?= htmlspecialchars($offer["company"] ?: $customerName) ?></span>
								<span class="block text-xs text-text-muted">
									<?= $offer["company"] !== "" && $customerName !== "" ? htmlspecialchars($customerName) . " · " : "" ?>Kd.-Nr. <?= $offer["customer_id"] ?>
								</span>
							</td>
							<td><?= htmlspecialchars((string) ($offer["customer_reference"] ?? "")) ?: '<span class="text-text-muted">–</span>' ?></td>
							<td class="tabular-nums"><?= $offer["creation_date"] !== null ? date("d.m.Y", (int) strtotime($offer["creation_date"])) : "–" ?></td>
							<td class="tabular-nums">
								<?php if ($validUntil === false): ?>
									<span class="text-text-muted">–</span>
								<?php elseif ($isExpired): ?>
									<span class="stamp stamp-warn" title="Gültigkeit abgelaufen"><?= date("d.m.Y", $validUntil) ?></span>
								<?php else: ?>
									<?= date("d.m.Y", $validUntil) ?>
								<?php endif; ?>
							</td>
							<td class="text-right tabular-nums"><?= (int) $offer["item_count"] ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<div id="insTemp"></div>
