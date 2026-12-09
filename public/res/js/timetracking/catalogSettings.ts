import { ajax } from "js-classes/ajax";
import { notification } from "js-classes/notifications";

import { createCustomerPicker } from "../classes/customerPicker";
import { notifyFailure } from "../classes/feedback";

type Activity = { id: number; name: string; hourlyRate: number | null; billable: boolean; archived: boolean };
type Project = { id: number; name: string; customerId: number | null; customerName: string | null; archived: boolean };

/**
 * Einstellungen › Tätigkeiten und Projekte. Jede Zeile speichert bei Änderung sofort;
 * gelöscht wird nicht, nur archiviert (alte Zeiteinträge behalten so ihre Zuordnung).
 */
export const initTimeCatalogSettings = () => {
    const activityList = document.getElementById("activityList");
    const projectList = document.getElementById("projectList");
    if (!activityList || !projectList) return;

    loadActivities(activityList);
    loadProjects(projectList);
    initAddActivity(activityList);
    initAddProject(projectList);
}

/* Tätigkeiten */

const loadActivities = async (list: HTMLElement) => {
    const r = await ajax.get<Activity[]>("/api/v1/time-tracking/activities");
    if (!r.success) {
        notifyFailure(r, "Die Tätigkeiten konnten nicht geladen werden.");
        return;
    }

    list.replaceChildren(listHeader(["Name", "€/h", "abrechenbar", "archiviert"], 2, "grid-cols-[minmax(0,1fr)_6rem_5.5rem_4.5rem]"));
    if (r.data.length === 0) list.append(emptyHint("Noch keine Tätigkeiten angelegt."));
    r.data.forEach(activity => list.append(activityRow(activity)));
}

const activityRow = (activity: Activity): HTMLElement => {
    const row = rowElement("grid-cols-[minmax(0,1fr)_6rem_5.5rem_4.5rem]", activity.archived);
    const name = textInput(activity.name, "Name", 64);
    const rate = textInput(formatRate(activity.hourlyRate), "Stundensatz in Euro");
    rate.placeholder = "Standard";
    rate.inputMode = "decimal";
    const billable = checkbox(activity.billable, "abrechenbar");
    const archived = checkbox(activity.archived, "archiviert");

    let saved = activity;
    const save = async () => {
        const r = await ajax.put<Activity>(`/api/v1/time-tracking/activities/${activity.id}`, {
            name: name.value,
            hourlyRate: rate.value,
            billable: billable.checked,
            archived: archived.checked,
        });
        if (!r.success) {
            notifyFailure(r, "Die Tätigkeit konnte nicht gespeichert werden.");
            name.value = saved.name;
            rate.value = formatRate(saved.hourlyRate);
            billable.checked = saved.billable;
            archived.checked = saved.archived;
            return;
        }
        saved = r.data;
        rate.value = formatRate(saved.hourlyRate);
        row.classList.toggle("opacity-60", saved.archived);
        notification("", "success");
    }

    [name, rate, billable, archived].forEach(el => el.addEventListener("change", save));
    row.append(name, rate, centered(billable), centered(archived));
    return row;
}

const initAddActivity = (list: HTMLElement) => {
    const form = document.getElementById("addActivity") as HTMLFormElement | null;
    form?.addEventListener("submit", async e => {
        e.preventDefault();
        const data = new FormData(form);
        const r = await ajax.post<Activity>("/api/v1/time-tracking/activities", {
            name: data.get("name"),
            hourlyRate: data.get("hourlyRate"),
            billable: data.get("billable") !== null,
        });
        if (!r.success) {
            notifyFailure(r, "Die Tätigkeit konnte nicht angelegt werden.");
            return;
        }
        form.reset();
        list.querySelector("[data-empty]")?.remove();
        list.append(activityRow(r.data));
    });
}

/* Projekte */

const loadProjects = async (list: HTMLElement) => {
    const r = await ajax.get<Project[]>("/api/v1/time-tracking/projects");
    if (!r.success) {
        notifyFailure(r, "Die Projekte konnten nicht geladen werden.");
        return;
    }

    list.replaceChildren(listHeader(["Name", "Kunde", "archiviert"], 2, "grid-cols-[minmax(0,1fr)_14rem_4.5rem]"));
    if (r.data.length === 0) list.append(emptyHint("Noch keine Projekte angelegt."));
    r.data.forEach(project => list.append(projectRow(project)));
}

const projectRow = (project: Project): HTMLElement => {
    const row = rowElement("grid-cols-[minmax(0,1fr)_14rem_4.5rem]", project.archived);
    const name = textInput(project.name, "Name", 128);
    const archived = checkbox(project.archived, "archiviert");

    const customerCell = document.createElement("div");
    customerCell.className = "relative";
    const customerInput = textInput("", "Kunde");
    customerInput.placeholder = "intern";
    customerCell.append(customerInput);

    let saved = project;
    const toPicked = (p: Project) => p.customerId !== null ? { id: p.customerId, name: p.customerName ?? `Kunde ${p.customerId}` } : null;

    const save = async () => {
        const r = await ajax.put<Project>(`/api/v1/time-tracking/projects/${project.id}`, {
            name: name.value,
            customerId: customer.getValue()?.id ?? null,
            archived: archived.checked,
        });
        if (!r.success) {
            notifyFailure(r, "Das Projekt konnte nicht gespeichert werden.");
            name.value = saved.name;
            customer.setValue(toPicked(saved));
            archived.checked = saved.archived;
            return;
        }
        saved = r.data;
        row.classList.toggle("opacity-60", saved.archived);
        notification("", "success");
    }

    const customer = createCustomerPicker(customerInput, () => save());
    customer.setValue(toPicked(project));

    [name, archived].forEach(el => el.addEventListener("change", save));
    row.append(name, customerCell, centered(archived));
    return row;
}

const initAddProject = (list: HTMLElement) => {
    const form = document.getElementById("addProject") as HTMLFormElement | null;
    const customerInput = document.getElementById("newProjectCustomer") as HTMLInputElement | null;
    if (!form || !customerInput) return;

    const customer = createCustomerPicker(customerInput, () => {});

    form.addEventListener("submit", async e => {
        e.preventDefault();
        const data = new FormData(form);
        const r = await ajax.post<Project>("/api/v1/time-tracking/projects", {
            name: data.get("name"),
            customerId: customer.getValue()?.id ?? null,
        });
        if (!r.success) {
            notifyFailure(r, "Das Projekt konnte nicht angelegt werden.");
            return;
        }
        form.reset();
        customer.setValue(null);
        list.querySelector("[data-empty]")?.remove();
        list.append(projectRow(r.data));
    });
}

/* Bausteine */

/** Spaltenköpfe; ab Index centerFrom mittig (Checkbox-Spalten) */
const listHeader = (labels: string[], centerFrom: number, columns: string): HTMLElement => {
    const header = document.createElement("div");
    header.className = `grid ${columns} gap-2 pb-1 border-b border-line text-xs font-semibold text-text-muted`;
    labels.forEach((label, index) => {
        const cell = document.createElement("span");
        cell.textContent = label;
        if (index >= centerFrom) cell.className = "text-center";
        header.append(cell);
    });
    return header;
}

const rowElement = (columns: string, archived: boolean): HTMLElement => {
    const row = document.createElement("div");
    row.className = `grid ${columns} gap-2 items-center py-1.5 border-b border-line-soft`;
    row.classList.toggle("opacity-60", archived);
    return row;
}

const emptyHint = (text: string): HTMLElement => {
    const hint = document.createElement("p");
    hint.className = "py-2 text-sm text-text-muted";
    hint.dataset.empty = "true";
    hint.textContent = text;
    return hint;
}

const textInput = (value: string, label: string, maxLength?: number): HTMLInputElement => {
    const input = document.createElement("input");
    input.type = "text";
    input.className = "input-primary w-full m-0";
    input.value = value;
    input.setAttribute("aria-label", label);
    if (maxLength) input.maxLength = maxLength;
    return input;
}

const checkbox = (checked: boolean, label: string): HTMLInputElement => {
    const input = document.createElement("input");
    input.type = "checkbox";
    input.checked = checked;
    input.setAttribute("aria-label", label);
    return input;
}

/** Checkbox unter ihrer Spaltenüberschrift mittig */
const centered = (el: HTMLElement): HTMLElement => {
    const cell = document.createElement("div");
    cell.className = "flex justify-center";
    cell.append(el);
    return cell;
}

const formatRate = (rate: number | null): string => {
    return rate === null ? "" : rate.toFixed(2).replace(".", ",");
}
