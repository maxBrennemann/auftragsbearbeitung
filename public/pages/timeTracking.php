<?php

use Src\Classes\Project\Icon;
use Src\Classes\Project\User;

?>
<section class="defCont">
    <div class="section-head">
        <h2 class="section-title">Zeiterfassung</h2>
        <span class="section-meta">die laufende Zeit erscheint auch oben in der Kopfzeile, wenn in den Einstellungen aktiviert</span>
    </div>
    <!-- Zuordnung: vor dem Start wählbar, während der Timer läuft wird jede Änderung sofort gespeichert -->
    <div class="flex flex-wrap items-end gap-4 mb-4" id="timeAssignment">
        <div class="field relative flex-1 min-w-48">
            <label class="field-label" for="ttCustomer">Kunde</label>
            <input type="text" class="input-primary" id="ttCustomer" placeholder="Kunde suchen">
        </div>
        <label class="field flex-[1.3] min-w-56">
            <span class="field-label">Auftrag</span>
            <select class="input-primary" id="ttOrder">
                <option value="">kein Auftrag</option>
            </select>
        </label>
        <label class="field flex-1 min-w-48">
            <span class="field-label">Projekt</span>
            <select class="input-primary" id="ttProject">
                <option value="">kein Projekt</option>
            </select>
        </label>
        <label class="field flex-1 min-w-44">
            <span class="field-label">Tätigkeit</span>
            <select class="input-primary" id="ttActivity">
                <option value="">keine Tätigkeit</option>
            </select>
        </label>
        <label class="inline-flex items-center gap-2 h-8 font-semibold">
            <input type="checkbox" id="ttBillable">
            abrechenbar
        </label>
    </div>
    <div class="flex flex-wrap items-center gap-4">
        <label class="relative inline-flex items-center cursor-pointer">
            <input type="checkbox" value="" class="sr-only peer" data-fun="startStopTime" data-binding="true" id="startStopChecked">
            <div class="w-11 h-6 bg-line rounded-full peer peer-focus-visible:ring-2 peer-focus-visible:ring-ink peer-focus-visible:ring-offset-2 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:start-0.5 after:bg-white after:border-line after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-ink"></div>
            <span class="ms-3 font-semibold" id="statusTimeTracking">Zeiterfassung <span id="updateStartStopName">starten</span></span>
        </label>
        <span class="font-semibold tabular-nums" id="timerElapsed" aria-live="off">00:00:00</span>
        <div class="flex items-center gap-2">
            <button class="btn-secondary" id="pauseCurrentTracking" data-fun="pauseCurrentTracking" data-binding="true" disabled><?= Icon::get("pause") ?><span id="pauseLabel">Pausieren</span></button>
            <button class="btn-secondary" disabled data-fun="cancelCurrentTracking" data-binding="true" id="cancelCurrentTracking">Abbrechen</button>
        </div>
    </div>
</section>

<!-- Auswertung: alle sehen alle Zeiten; Filter wirken auf Kennzahlen, Summen, Arbeitszeit und Einträge (timetracking/report.ts) -->
<section class="defCont" id="timeReport" data-user-id="<?= User::getCurrentUserId() ?>">
    <div class="section-head">
        <h2 class="section-title">Erfasste Zeiten</h2>
        <span class="section-meta">alle Mitarbeiter, bearbeiten und löschen nur eigene</span>
    </div>

    <div class="flex flex-wrap items-end gap-4 mb-3">
        <div class="btn-group" role="group" aria-label="Zeitraum" id="reportPeriod">
            <button type="button" aria-pressed="false" data-period="all">Alle</button>
            <button type="button" aria-pressed="false" data-period="today">Heute</button>
            <button type="button" aria-pressed="false" data-period="week">Diese Woche</button>
            <button type="button" aria-pressed="false" data-period="month">Dieser Monat</button>
            <button type="button" aria-pressed="false" data-period="lastMonth">Letzter Monat</button>
        </div>
        <div class="flex items-end gap-2">
            <label class="field">
                <span class="field-label">Von</span>
                <input type="date" class="input-primary" id="reportFrom">
            </label>
            <label class="field">
                <span class="field-label">Bis</span>
                <input type="date" class="input-primary" id="reportTo">
            </label>
        </div>
    </div>
    <div class="flex flex-wrap items-end gap-4 mb-4">
        <label class="field flex-1 min-w-40">
            <span class="field-label">Mitarbeiter</span>
            <select class="input-primary" id="reportUser"><option value="">Alle</option></select>
        </label>
        <div class="field relative flex-1 min-w-48">
            <label class="field-label" for="reportCustomer">Kunde</label>
            <input type="text" class="input-primary" id="reportCustomer" placeholder="alle Kunden">
        </div>
        <label class="field flex-1 min-w-40">
            <span class="field-label">Projekt</span>
            <select class="input-primary" id="reportProject"><option value="">Alle</option></select>
        </label>
        <label class="field flex-1 min-w-40">
            <span class="field-label">Tätigkeit</span>
            <select class="input-primary" id="reportActivity"><option value="">Alle</option></select>
        </label>
        <label class="field flex-1 min-w-44">
            <span class="field-label">Status</span>
            <select class="input-primary" id="reportStatus">
                <option value="all">Alle</option>
                <option value="billable">abrechenbar</option>
                <option value="open">abrechenbar, offen</option>
                <option value="transferred">übernommen</option>
                <option value="nonbillable">nicht abrechenbar</option>
            </select>
        </label>
    </div>

    <div class="mb-4 grid grid-cols-2 lg:grid-cols-4 bg-sheet border border-line-soft rounded-control overflow-hidden">
        <div class="kpi kpi-main">
            <span class="kpi-label">Erfasst</span>
            <span class="kpi-value" id="kpiTotal">–</span>
            <span class="kpi-delta" id="kpiEntries"></span>
        </div>
        <div class="kpi">
            <span class="kpi-label">Abrechenbar</span>
            <span class="kpi-value" id="kpiBillable">–</span>
            <span class="kpi-delta" id="kpiBillableShare"></span>
        </div>
        <div class="kpi">
            <span class="kpi-label">Noch offen</span>
            <span class="kpi-value" id="kpiOpen">–</span>
            <span class="kpi-delta">abrechenbar, nicht übernommen</span>
        </div>
        <div class="kpi">
            <span class="kpi-label">Wert offen</span>
            <span class="kpi-value" id="kpiOpenValue">–</span>
            <span class="kpi-delta">nach Satz der Tätigkeit</span>
        </div>
    </div>

    <div class="grid gap-4 mb-4 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div class="sheet">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <span class="group-label">Summen nach</span>
                <div class="btn-group" role="group" aria-label="Summen nach" id="reportGroupBy">
                    <button type="button" aria-pressed="false" data-group="customer">Kunde/Projekt</button>
                    <button type="button" aria-pressed="false" data-group="order">Auftrag</button>
                    <button type="button" aria-pressed="false" data-group="activity">Tätigkeit</button>
                    <button type="button" aria-pressed="false" data-group="user">Mitarbeiter</button>
                </div>
            </div>
            <div id="reportGroups" class="overflow-x-auto"></div>
        </div>
        <div class="sheet">
            <span class="group-label mb-1">Arbeitszeit</span>
            <p class="field-hint mb-2">Erfasste Stunden gegen die maximale Wochenarbeitszeit aus dem Mitarbeiterprofil, anteilig für die Werktage im Zeitraum bis heute (ohne Feiertage).</p>
            <div id="reportWorkload"></div>
        </div>
    </div>

    <span class="group-label mb-2">Einträge</span>
    <div class="relative">
        <div id="timeTrackingTable" class="overflow-auto"></div>
    </div>
</section>

<section class="defCont">
    <div class="section-head">
        <h2 class="section-title">Noch abzurechnen</h2>
        <span class="section-meta">alle Zeiträume, abrechenbar und noch nicht als Zeitposten übernommen</span>
    </div>
    <div id="openTime"></div>
</section>

<!-- Dialog beim Stoppen; timeTracking.ts schaltet hidden/flex um -->
<div class="hidden overflow-y-auto overflow-x-hidden fixed inset-0 z-50 justify-center items-center w-full max-h-full bg-white/75" id="askTask" role="dialog" aria-modal="true" aria-labelledby="askTaskTitle">
    <div class="relative w-[28rem] max-w-[calc(100%-2rem)] bg-white border border-line rounded-box shadow-xl">
        <div class="p-4">
            <p class="section-title" id="askTaskTitle">Was hast du gemacht?</p>
            <label class="field mt-3">
                <span class="field-label">Beschreibung der Tätigkeit</span>
                <input type="text" class="input-primary w-full" id="getTask">
            </label>
        </div>
        <div class="flex flex-row-reverse gap-2 px-4 py-3 border-t border-line-soft bg-[#f6f7f8] rounded-b-box">
            <button class="btn-primary" data-fun="sendTimeTracking" data-binding="true">Zeit speichern</button>
            <button class="btn-secondary" data-fun="cancelTimeTracking" data-binding="true">Abbrechen</button>
        </div>
    </div>
</div>
