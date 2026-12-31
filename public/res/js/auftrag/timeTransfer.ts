import { ajax } from "js-classes/ajax";
import { notification } from "js-classes/notifications";

import { notifyFailure } from "../classes/feedback";
import { type ActiveTimer, setActiveTimer } from "../classes/timetracking";

type OpenEntry = {
    id: number;
    date: string;
    userName: string;
    activityId: number | null;
    activityName: string | null;
    hourlyRate: number | null;
    durationMs: number;
    task: string;
};

type Group = {
    activityId: number | null;
    name: string;
    entries: OpenEntry[];
    minutes: number;
};

/** vom Nutzer geänderte Werte je Tätigkeit; bleiben beim An-/Abwählen von Einträgen erhalten */
type GroupInput = { wage?: string; description?: string };

const state = {
    orderId: 0,
    entries: [] as OpenEntry[],
    selected: new Set<number>(),
    /** beim letzten Laden bekannte Einträge, um neue vorauszuwählen */
    knownIds: new Set<number>(),
    defaultWage: 0,
    inputs: new Map<number, GroupInput>(),
    onTransferred: (() => {}) as (price: number) => void,
};

/**
 * Abschnitt „Erfasste Zeiten“ im Auftrag: offene Zeiten auswählen und je Tätigkeit
 * als Zeitposten übernehmen (Stundensatz und Beschreibung vorher änderbar).
 * onTransferred bekommt den neuen Auftragspreis, damit die Postenliste neu geladen werden kann.
 */
export const initTimeTransfer = (orderId: number, onTransferred: (price: number) => void) => {
    if (!document.getElementById("timeTransferContent")) return;

    state.orderId = orderId;
    state.onTransferred = onTransferred;

    document.getElementById("startOrderTimer")?.addEventListener("click", startTimer);
    reloadTimeTransfer();
}

/** neu laden, z. B. nachdem ein Posten gelöscht wurde (die Einträge sind dann wieder frei) */
export const reloadTimeTransfer = async () => {
    if (state.orderId === 0) return;

    const r = await ajax.get<{ entries: OpenEntry[]; defaultWage: number }>(`/api/v1/time-tracking/order/${state.orderId}`);
    if (!r.success) {
        notifyFailure(r, "Die erfassten Zeiten konnten nicht geladen werden.");
        return;
    }

    state.entries = r.data.entries;
    state.defaultWage = Number(r.data.defaultWage) || 0;
    // Auswahl behalten, neue Einträge sind vorausgewählt
    const known = new Set(state.entries.map(e => e.id));
    state.selected = new Set([...known].filter(id => state.selected.has(id) || !state.knownIds.has(id)));
    state.knownIds = known;
    render();
}

const startTimer = async () => {
    const r = await ajax.post<{ timer: ActiveTimer }>("/api/v1/time-tracking/start", { orderId: state.orderId });
    if (!r.success) {
        notifyFailure(r, "Die Zeiterfassung konnte nicht gestartet werden.");
        return;
    }
    setActiveTimer(r.data.timer);
    notification("Zeiterfassung für diesen Auftrag gestartet", "success");
}

const render = () => {
    const container = document.getElementById("timeTransferContent") as HTMLElement;

    if (state.entries.length === 0) {
        const hint = document.createElement("p");
        hint.className = "text-sm text-text-muted";
        hint.textContent = "Keine offenen Zeiten. Gestoppte Zeiten mit diesem Auftrag und „abrechenbar“ erscheinen hier.";
        container.replaceChildren(hint);
        return;
    }

    container.replaceChildren(entriesTable(), preview());
}

const entriesTable = (): HTMLElement => {
    const wrapper = document.createElement("div");
    wrapper.className = "overflow-x-auto";

    const table = document.createElement("table");
    table.className = "w-full";

    const allSelected = state.entries.every(e => state.selected.has(e.id));
    const selectAll = checkbox(allSelected, "Alle auswählen", checked => {
        state.selected = checked ? new Set(state.entries.map(e => e.id)) : new Set();
        render();
    });

    const head = table.createTHead().insertRow();
    head.append(cell("th", selectAll));
    ["Datum", "Mitarbeiter", "Tätigkeit", "Dauer", "Beschreibung"].forEach(label => {
        const th = cell("th", label);
        if (label === "Dauer") th.classList.add("text-right");
        head.append(th);
    });

    const body = table.createTBody();
    state.entries.forEach(entry => {
        const row = body.insertRow();
        row.append(
            cell("td", checkbox(state.selected.has(entry.id), "Auswählen", checked => {
                if (checked) state.selected.add(entry.id);
                else state.selected.delete(entry.id);
                render();
            })),
            cell("td", entry.date),
            cell("td", entry.userName),
            cell("td", entry.activityName ?? "–"),
            cell("td", formatMinutes(Math.round(entry.durationMs / 60000)), "text-right tabular-nums whitespace-nowrap"),
            cell("td", entry.task),
        );
    });

    wrapper.append(table);
    return wrapper;
}

/** je Tätigkeit ein Posten; Stundensatz und Beschreibung lassen sich vor dem Übernehmen ändern */
const preview = (): HTMLElement => {
    const sheet = document.createElement("div");
    sheet.className = "sheet mt-3";

    const label = document.createElement("span");
    label.className = "group-label mb-2";
    label.textContent = "Wird übernommen als";
    sheet.append(label);

    const groups = buildGroups();
    if (groups.length === 0) {
        const hint = document.createElement("p");
        hint.className = "text-sm text-text-muted";
        hint.textContent = "Keine Einträge ausgewählt.";
        sheet.append(hint);
    }

    groups.forEach(group => sheet.append(groupRow(group)));

    const footer = document.createElement("div");
    footer.className = "flex flex-wrap items-center justify-end gap-4 mt-3";

    const invoiceLabel = document.createElement("label");
    invoiceLabel.className = "inline-flex items-center gap-2 text-sm";
    const addToInvoice = document.createElement("input");
    addToInvoice.type = "checkbox";
    addToInvoice.checked = true;
    addToInvoice.id = "timeTransferAddToInvoice";
    invoiceLabel.append(addToInvoice, "Auf die Rechnung übernehmen");

    /* ausgestellte Rechnung (data-invoice-locked aus invoiceItemsView.php): nur noch interne Posten möglich */
    if (document.getElementById("auftragsPostenTable")?.dataset.invoiceLocked === "true") {
        addToInvoice.checked = false;
        addToInvoice.disabled = true;
        invoiceLabel.classList.add("opacity-50", "cursor-not-allowed");
        invoiceLabel.title = "Die Rechnung ist ausgestellt, übernommene Zeiten werden interne Posten.";
    }

    const submit = document.createElement("button");
    submit.type = "button";
    submit.className = "btn-primary";
    submit.textContent = groups.length > 1 ? `Als ${groups.length} Zeitposten übernehmen` : "Als Zeitposten übernehmen";
    submit.disabled = groups.length === 0;
    submit.addEventListener("click", () => transfer(groups, addToInvoice.checked, submit));

    footer.append(invoiceLabel, submit);
    sheet.append(footer);
    return sheet;
}

const groupRow = (group: Group): HTMLElement => {
    const key = group.activityId ?? 0;
    const input = state.inputs.get(key) ?? {};
    state.inputs.set(key, input);

    const row = document.createElement("div");
    row.className = "grid gap-2 items-end py-2 border-b border-line-soft md:grid-cols-[12rem_7rem_minmax(0,1fr)_7rem]";

    const title = document.createElement("div");
    title.className = "text-sm";
    const name = document.createElement("div");
    name.className = "font-semibold";
    name.textContent = group.name;
    const duration = document.createElement("div");
    duration.className = "text-text-muted tabular-nums";
    duration.textContent = `${formatMinutes(group.minutes)} · ${group.entries.length} ${group.entries.length === 1 ? "Eintrag" : "Einträge"}`;
    title.append(name, duration);

    const wage = field("€/h", "text");
    wage.input.inputMode = "decimal";
    wage.input.value = input.wage ?? formatNumber(defaultWage(group));

    const description = field("Beschreibung", "text");
    description.input.value = input.description ?? defaultDescription(group);

    const amount = document.createElement("div");
    amount.className = "text-right font-semibold tabular-nums pb-1.5";
    const updateAmount = () => {
        const value = parseNumber(wage.input.value);
        amount.textContent = value === null ? "–" : formatEur(group.minutes / 60 * value);
    }
    updateAmount();

    wage.input.addEventListener("input", () => {
        input.wage = wage.input.value;
        updateAmount();
    });
    description.input.addEventListener("input", () => {
        input.description = description.input.value;
    });

    row.dataset.activityId = String(key);
    row.append(title, wage.label, description.label, amount);
    return row;
}

const transfer = async (groups: Group[], addToInvoice: boolean, button: HTMLButtonElement) => {
    const payloadGroups = [];
    for (const group of groups) {
        const input = state.inputs.get(group.activityId ?? 0) ?? {};
        const wage = parseNumber(input.wage ?? formatNumber(defaultWage(group)));
        if (wage === null || wage < 0) {
            notification(`Bitte für „${group.name}“ einen gültigen Stundensatz angeben.`, "failure");
            return;
        }
        payloadGroups.push({
            activityId: group.activityId,
            wage,
            description: input.description ?? defaultDescription(group),
        });
    }

    button.disabled = true;
    const r = await ajax.post<{ price: number }>(`/api/v1/time-tracking/order/${state.orderId}/transfer`, {
        entryIds: groups.flatMap(g => g.entries.map(e => e.id)),
        groups: payloadGroups,
        addToInvoice,
    });
    button.disabled = false;

    if (!r.success) {
        notifyFailure(r, "Die Zeiten konnten nicht übernommen werden.");
        // z. B. gleichzeitig von jemand anderem übernommen
        if (r.status === 409) reloadTimeTransfer();
        return;
    }

    notification("", "success");
    state.inputs.clear();
    state.onTransferred(r.data.price);
    reloadTimeTransfer();
}

const buildGroups = (): Group[] => {
    const groups = new Map<number, Group>();
    state.entries.filter(e => state.selected.has(e.id)).forEach(entry => {
        const key = entry.activityId ?? 0;
        if (!groups.has(key)) {
            groups.set(key, { activityId: entry.activityId, name: entry.activityName ?? "Ohne Tätigkeit", entries: [], minutes: 0 });
        }
        groups.get(key)?.entries.push(entry);
    });

    // minutengenau: erst die Dauer summieren, dann runden (wie auf dem Server)
    groups.forEach(group => {
        group.minutes = Math.round(group.entries.reduce((sum, e) => sum + e.durationMs, 0) / 60000);
    });
    return [...groups.values()];
}

const defaultWage = (group: Group): number => {
    return group.entries[0]?.hourlyRate ?? state.defaultWage;
}

const defaultDescription = (group: Group): string => {
    const tasks = [...new Set(group.entries.map(e => e.task.trim()).filter(t => t !== ""))];
    const name = group.activityId === null ? "Arbeitszeit" : group.name;
    return tasks.length > 0 ? `${name}: ${tasks.join("; ")}` : name;
}

/* Bausteine */

const cell = (tag: "th" | "td", content: string | HTMLElement, className = ""): HTMLTableCellElement => {
    const el = document.createElement(tag);
    if (className) el.className = className;
    el.append(content);
    return el;
}

const checkbox = (checked: boolean, label: string, onChange: (checked: boolean) => void): HTMLInputElement => {
    const input = document.createElement("input");
    input.type = "checkbox";
    input.checked = checked;
    input.setAttribute("aria-label", label);
    input.addEventListener("change", () => onChange(input.checked));
    return input;
}

const field = (labelText: string, type: string) => {
    const label = document.createElement("label");
    label.className = "field";
    const span = document.createElement("span");
    span.className = "field-label";
    span.textContent = labelText;
    const input = document.createElement("input");
    input.type = type;
    input.className = "input-primary";
    label.append(span, input);
    return { label, input };
}

const formatMinutes = (minutes: number): string => {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return `${h}:${String(m).padStart(2, "0")} h`;
}

const formatNumber = (value: number): string => value.toFixed(2).replace(".", ",");

const parseNumber = (value: string): number | null => {
    const parsed = Number(value.trim().replace(",", "."));
    return value.trim() === "" || isNaN(parsed) ? null : parsed;
}

const formatEur = (value: number): string => new Intl.NumberFormat("de-DE", {
    "style": "currency",
    "currency": "EUR",
}).format(value);
