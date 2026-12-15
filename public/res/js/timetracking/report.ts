import { ajax } from "js-classes/ajax";
import { notification } from "js-classes/notifications";

import { createCustomerPicker, type CustomerPicker } from "../classes/customerPicker";
import { escapeHtml, notifyFailure } from "../classes/feedback";
import { renderTable } from "../classes/table";
import { Url } from "../utils/url";

import { openEntryCreator, openEntryEditor } from "./entryEditor";

type Sums = { totalMs: number; billableMs: number; openMs: number; openValue: number };
type Group = Sums & { key: string; label: string; orderId: number | null };
type Workload = { userId: number; name: string; workedMs: number; maxHours: number | null };
type Entry = Record<string, string | number | boolean> & { id: number; own: boolean };
type Report = { entries: Entry[]; totals: Sums; groups: Group[]; workload: Workload[] | null; customerName: string | null };
type Open = {
    orders: { orderId: number; title: string; customerName: string | null; openMs: number; openValue: number; entries: number }[];
    withoutOrder: { label: string; openMs: number; openValue: number; entries: number }[];
    totals: { openMs: number; openValue: number; orders: number };
};
type FilterOptions = {
    users: { id: number; name: string }[];
    activities: { id: number; name: string; archived: boolean }[];
    projects: { id: number; name: string; customerName: string | null; archived: boolean }[];
};

type Period = "all" | "today" | "week" | "month" | "lastMonth" | "custom";

const el = {
    from: () => document.getElementById("reportFrom") as HTMLInputElement,
    to: () => document.getElementById("reportTo") as HTMLInputElement,
    user: () => document.getElementById("reportUser") as HTMLSelectElement,
    project: () => document.getElementById("reportProject") as HTMLSelectElement,
    activity: () => document.getElementById("reportActivity") as HTMLSelectElement,
    status: () => document.getElementById("reportStatus") as HTMLSelectElement,
};

const state = {
    period: "week" as Period,
    groupBy: "customer",
    customer: null as CustomerPicker | null,
    /** verhindert, dass eine ältere Antwort eine neuere überschreibt */
    requestNo: 0,
};

/**
 * Auswertung auf der Zeiterfassungsseite. Filter stehen in der URL, damit ein Link
 * dieselbe Ansicht öffnet. Vorgabe: diese Woche, nur eigene Zeiten.
 */
export const initReport = async (currentUserId: number) => {
    if (!document.getElementById("timeReport")) return;

    await loadFilterOptions();
    state.customer = createCustomerPicker(document.getElementById("reportCustomer") as HTMLInputElement, () => onFilterChange());
    applyQuery(currentUserId);

    document.querySelectorAll<HTMLButtonElement>("#reportPeriod [data-period]").forEach(btn => {
        btn.addEventListener("click", () => {
            setPeriod(btn.dataset.period as Period);
            onFilterChange();
        });
    });
    [el.from(), el.to()].forEach(input => input.addEventListener("change", () => {
        state.period = "custom";
        markButtons("#reportPeriod [data-period]", "period", "");
        onFilterChange();
    }));
    [el.user(), el.project(), el.activity(), el.status()].forEach(select => select.addEventListener("change", onFilterChange));

    document.querySelectorAll<HTMLButtonElement>("#reportGroupBy [data-group]").forEach(btn => {
        btn.addEventListener("click", () => {
            state.groupBy = btn.dataset.group ?? "customer";
            markButtons("#reportGroupBy [data-group]", "group", state.groupBy);
            onFilterChange();
        });
    });

    document.getElementById("addEntry")?.addEventListener("click", () => {
        openEntryCreator(saved => {
            if (!saved) return;
            reloadReport();
            loadOpenTime();
        });
    });

    reloadReport();
    loadOpenTime();
}

/** nach Stoppen eines Timers oder Löschen eines Eintrags */
export const reloadReport = async () => {
    const current = ++state.requestNo;
    const r = await ajax.get<Report>("/api/v1/time-tracking/report", currentFilters());
    if (current !== state.requestNo) return;
    if (!r.success) {
        notifyFailure(r, "Die Auswertung konnte nicht geladen werden.");
        return;
    }

    const customer = state.customer?.getValue();
    if (customer && r.data.customerName && customer.name !== r.data.customerName) {
        state.customer?.setValue({ id: customer.id, name: r.data.customerName });
    }

    renderTotals(r.data.totals, r.data.entries.length);
    renderGroups(r.data.groups);
    renderWorkload(r.data.workload);
    renderEntries(r.data.entries);
}

export const loadOpenTime = async () => {
    const r = await ajax.get<Open>("/api/v1/time-tracking/open");
    if (!r.success) {
        notifyFailure(r, "Die offenen Stunden konnten nicht geladen werden.");
        return;
    }
    renderOpen(r.data);
}

const onFilterChange = () => {
    Url.updateQuery({
        period: state.period === "custom" ? "" : state.period,
        from: state.period === "custom" ? el.from().value : "",
        to: state.period === "custom" ? el.to().value : "",
        user: el.user().value === "" ? "all" : el.user().value,
        customer: state.customer?.getValue() ? String(state.customer.getValue()?.id) : "",
        project: el.project().value,
        activity: el.activity().value,
        status: el.status().value === "all" ? "" : el.status().value,
        groupBy: state.groupBy === "customer" ? "" : state.groupBy,
    }, [], { replace: true });
    reloadReport();
}

const currentFilters = (): Record<string, string> => ({
    from: el.from().value,
    to: el.to().value,
    userId: el.user().value,
    customerId: String(state.customer?.getValue()?.id ?? ""),
    projectId: el.project().value,
    activityId: el.activity().value,
    status: el.status().value,
    groupBy: state.groupBy,
});

/** Filter aus der URL übernehmen; ohne Angabe: diese Woche, eigene Zeiten */
const applyQuery = (currentUserId: number) => {
    const q = Url.query();

    if (q.from || q.to) {
        state.period = "custom";
        el.from().value = q.from ?? "";
        el.to().value = q.to ?? "";
        markButtons("#reportPeriod [data-period]", "period", "");
    } else {
        setPeriod((q.period as Period) || "week");
    }

    el.user().value = q.user === "all" ? "" : (q.user ?? String(currentUserId));
    el.project().value = q.project ?? "";
    el.activity().value = q.activity ?? "";
    el.status().value = q.status ?? "all";
    state.groupBy = q.groupBy ?? "customer";
    markButtons("#reportGroupBy [data-group]", "group", state.groupBy);

    // in der URL steht nur die Nummer; den Namen liefert die Auswertung (reloadReport)
    if (q.customer) {
        state.customer?.setValue({ id: Number(q.customer), name: `Kunde ${q.customer}` });
    }
}

const setPeriod = (period: Period) => {
    state.period = period;
    markButtons("#reportPeriod [data-period]", "period", period);

    const today = new Date();
    let from: Date | null = null;
    let to: Date | null = today;
    switch (period) {
        case "today":
            from = today;
            break;
        case "week": {
            const day = today.getDay();
            from = new Date(today.getFullYear(), today.getMonth(), today.getDate() - (day === 0 ? 6 : day - 1));
            break;
        }
        case "month":
            from = new Date(today.getFullYear(), today.getMonth(), 1);
            break;
        case "lastMonth":
            from = new Date(today.getFullYear(), today.getMonth() - 1, 1);
            to = new Date(today.getFullYear(), today.getMonth(), 0);
            break;
        default:
            to = null;
    }
    el.from().value = from ? localDate(from) : "";
    el.to().value = to ? localDate(to) : "";
}

const markButtons = (selector: string, dataKey: string, value: string) => {
    document.querySelectorAll<HTMLButtonElement>(selector).forEach(btn => {
        const active = btn.dataset[dataKey] === value;
        btn.classList.toggle("is-active", active);
        btn.setAttribute("aria-pressed", String(active));
    });
}

const loadFilterOptions = async () => {
    const r = await ajax.get<FilterOptions>("/api/v1/time-tracking/report-options");
    if (!r.success) {
        notifyFailure(r, "Die Filter konnten nicht geladen werden.");
        return;
    }
    fillSelect(el.user(), r.data.users.map(u => [u.id, u.name]));
    fillSelect(el.project(), r.data.projects.map(p => [p.id, `${p.name}${p.customerName ? ` · ${p.customerName}` : " (intern)"}${p.archived ? " (archiviert)" : ""}`]));
    fillSelect(el.activity(), r.data.activities.map(a => [a.id, `${a.name}${a.archived ? " (archiviert)" : ""}`]));
}

const fillSelect = (select: HTMLSelectElement, items: [number, string][]) => {
    const first = select.options[0];
    select.replaceChildren(first, ...items.map(([value, label]) => new Option(label, String(value))));
}

/* Darstellung */

const renderTotals = (totals: Sums, count: number) => {
    setText("kpiTotal", formatHours(totals.totalMs));
    setText("kpiEntries", count === 1 ? "1 Eintrag" : `${count} Einträge`);
    setText("kpiBillable", formatHours(totals.billableMs));
    setText("kpiBillableShare", totals.totalMs > 0 ? `${Math.round(totals.billableMs / totals.totalMs * 100)} % der erfassten Zeit` : "");
    setText("kpiOpen", formatHours(totals.openMs));
    setText("kpiOpenValue", formatEur(totals.openValue));
}

const renderGroups = (groups: Group[]) => {
    const container = document.getElementById("reportGroups") as HTMLElement;
    if (groups.length === 0) {
        container.replaceChildren(emptyHint("Keine Zeiten im gewählten Zeitraum."));
        return;
    }

    const max = Math.max(...groups.map(g => g.totalMs));
    const table = document.createElement("table");
    table.className = "w-full";
    const head = table.createTHead().insertRow();
    [["", ""], ["Erfasst", "text-right"], ["Abrechenbar", "text-right"], ["Offen", "text-right"], ["Wert offen", "text-right"]].forEach(([label, cls]) => {
        const th = document.createElement("th");
        th.textContent = label;
        if (cls) th.className = cls;
        head.append(th);
    });

    const body = table.createTBody();
    groups.forEach(group => {
        const row = body.insertRow();
        const name = row.insertCell();
        if (group.orderId !== null) {
            const link = document.createElement("a");
            link.className = "link-primary";
            link.href = `/auftrag?id=${group.orderId}`;
            link.textContent = group.label;
            name.append(link);
        } else {
            name.textContent = group.label;
        }
        name.append(bar(group.totalMs / max));

        [formatHours(group.totalMs), formatHours(group.billableMs), formatHours(group.openMs), formatEur(group.openValue)].forEach(value => {
            const cell = row.insertCell();
            cell.className = "text-right tabular-nums whitespace-nowrap";
            cell.textContent = value;
        });
    });

    container.replaceChildren(table);
}

const renderWorkload = (workload: Workload[] | null) => {
    const container = document.getElementById("reportWorkload") as HTMLElement;
    if (workload === null) {
        container.replaceChildren(emptyHint("Für den Vergleich einen Zeitraum wählen."));
        return;
    }
    if (workload.length === 0) {
        container.replaceChildren(emptyHint("Keine Zeiten und kein Maximum hinterlegt."));
        return;
    }

    const list = document.createElement("div");
    list.className = "flex flex-col gap-3";
    workload.forEach(w => {
        const worked = w.workedMs / 3_600_000;
        const item = document.createElement("div");

        const line = document.createElement("div");
        line.className = "flex justify-between gap-2 text-sm";
        const name = document.createElement("span");
        name.className = "font-semibold";
        name.textContent = w.name;
        const value = document.createElement("span");
        value.className = "tabular-nums";
        value.textContent = w.maxHours !== null
            ? `${formatHours(w.workedMs)} von ${formatHours(w.maxHours * 3_600_000)}`
            : `${formatHours(w.workedMs)} · kein Maximum`;
        line.append(name, value);
        item.append(line);

        if (w.maxHours !== null && w.maxHours > 0) {
            const ratio = worked / w.maxHours;
            item.append(bar(Math.min(ratio, 1), ratio > 1));
            if (ratio > 1) {
                const over = document.createElement("span");
                over.className = "text-xs font-semibold text-danger";
                over.textContent = `${formatHours((worked - w.maxHours) * 3_600_000)} über dem Maximum`;
                item.append(over);
            }
        }
        list.append(item);
    });
    container.replaceChildren(list);
}

const entryHeaders = [
    { key: "date", label: "Datum" },
    { key: "start", label: "Beginn" },
    { key: "stop", label: "Ende" },
    { key: "time", label: "Dauer" },
    { key: "user", label: "Mitarbeiter" },
    { key: "assignment", label: "Zuordnung" },
    { key: "activity", label: "Tätigkeit" },
    { key: "billable", label: "Abrechenbar" },
    { key: "task", label: "Beschreibung" },
    { key: "edit", label: "Geändert" },
];

const renderEntries = (entries: Entry[]) => {
    const container = document.getElementById("timeTrackingTable") as HTMLElement;
    container.replaceChildren();
    if (entries.length === 0) {
        container.append(emptyHint("Keine Einträge für diese Filter."));
        return;
    }

    // Tabellenzellen werden per innerHTML gesetzt, Freitext also escapen
    const rows = entries.map(entry => Object.fromEntries(Object.entries(entry).map(([k, v]) => [k, typeof v === "string" ? escapeHtml(v) : v])));
    const table = renderTable("timeTrackingTable", entryHeaders, rows, {
        hide: ["id", "own"],
        hideOptions: ["addRow", "check", "move", "add"],
        primaryKey: "id",
    });

    // fremde oder übernommene Einträge öffnet der Dialog nur zum Ansehen (mit Grund)
    table?.addEventListener("rowEdit", (event: Event) => {
        const id = Number((event as CustomEvent).detail.id);
        openEntryEditor(id, saved => {
            // neu zeichnen setzt auch den Bearbeiten-Knopf der Tabelle zurück
            reloadReport();
            if (saved) loadOpenTime();
        });
    });

    table?.addEventListener("rowDelete", async (event: Event) => {
        const detail = (event as CustomEvent).detail;
        const entry = entries.find(e => e.id === Number(detail.id));
        if (entry && !entry.own) {
            notification("Löschen geht nur bei eigenen Einträgen.", "failure");
            return;
        }
        if (!confirm("Diesen Eintrag löschen?")) return;

        const r = await ajax.delete(`/api/v1/time-tracking/${detail.id}`);
        if (!r.success) {
            notifyFailure(r, "Der Eintrag konnte nicht gelöscht werden.");
            return;
        }
        reloadReport();
        loadOpenTime();
    });
}

const renderOpen = (open: Open) => {
    const container = document.getElementById("openTime") as HTMLElement;
    if (open.orders.length === 0 && open.withoutOrder.length === 0) {
        container.replaceChildren(emptyHint("Alles abgerechnet: keine offenen abrechenbaren Zeiten."));
        return;
    }

    const table = document.createElement("table");
    table.className = "w-full";
    const head = table.createTHead().insertRow();
    [["Auftrag", ""], ["Kunde", ""], ["Einträge", "text-right"], ["Stunden", "text-right"], ["Wert", "text-right"]].forEach(([label, cls]) => {
        const th = document.createElement("th");
        th.textContent = label;
        if (cls) th.className = cls;
        head.append(th);
    });

    const body = table.createTBody();
    open.orders.forEach(order => {
        const row = body.insertRow();
        const link = document.createElement("a");
        link.className = "link-primary";
        link.href = `/auftrag?id=${order.orderId}`;
        link.textContent = `${order.orderId} · ${order.title}`;
        row.insertCell().append(link);
        row.insertCell().textContent = order.customerName ?? "";
        numberCells(row, [String(order.entries), formatHours(order.openMs), formatEur(order.openValue)]);
    });
    open.withoutOrder.forEach(item => {
        const row = body.insertRow();
        const cell = row.insertCell();
        cell.className = "text-text-muted";
        cell.textContent = "ohne Auftrag";
        cell.title = "Zeiten ohne Auftrag lassen sich nicht als Zeitposten übernehmen. Erst einem Auftrag zuordnen.";
        row.insertCell().textContent = item.label;
        numberCells(row, [String(item.entries), formatHours(item.openMs), formatEur(item.openValue)]);
    });

    const foot = table.createTFoot().insertRow();
    const label = foot.insertCell();
    label.colSpan = 3;
    label.className = "font-semibold";
    label.textContent = "Summe";
    numberCells(foot, [formatHours(open.totals.openMs), formatEur(open.totals.openValue)], "font-semibold");

    const wrapper = document.createElement("div");
    wrapper.className = "overflow-x-auto";
    wrapper.append(table);

    const parts: HTMLElement[] = [wrapper];
    if (open.withoutOrder.length > 0) {
        const hint = document.createElement("p");
        hint.className = "field-hint mt-2";
        hint.textContent = "Zeilen „ohne Auftrag“ lassen sich nicht übernehmen; ordne die Zeiten dafür einem Auftrag zu.";
        parts.push(hint);
    }
    container.replaceChildren(...parts);
}

/* Bausteine */

const numberCells = (row: HTMLTableRowElement, values: string[], extra = "") => {
    values.forEach(value => {
        const cell = row.insertCell();
        cell.className = `text-right tabular-nums whitespace-nowrap ${extra}`.trim();
        cell.textContent = value;
    });
}

/** schmaler Balken unter einem Namen (Anteil 0..1) */
const bar = (ratio: number, warn = false): HTMLElement => {
    const track = document.createElement("div");
    track.className = "mt-1 h-1.5 rounded-full bg-line-soft overflow-hidden";
    track.setAttribute("aria-hidden", "true");
    const fill = document.createElement("div");
    fill.className = `h-full rounded-full ${warn ? "bg-danger" : "bg-ink"}`;
    fill.style.width = `${Math.max(0, Math.min(ratio, 1)) * 100}%`;
    track.append(fill);
    return track;
}

const emptyHint = (text: string): HTMLElement => {
    const p = document.createElement("p");
    p.className = "text-sm text-text-muted";
    p.textContent = text;
    return p;
}

const setText = (id: string, text: string) => {
    const node = document.getElementById(id);
    if (node) node.textContent = text;
}

const formatHours = (ms: number): string => {
    const minutes = Math.round(ms / 60000);
    return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, "0")} h`;
}

const formatEur = (value: number): string => new Intl.NumberFormat("de-DE", { style: "currency", currency: "EUR" }).format(value);

/** JJJJ-MM-TT in lokaler Zeit (toISOString wäre UTC und kurz nach Mitternacht einen Tag zu früh) */
const localDate = (date: Date): string => {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}
