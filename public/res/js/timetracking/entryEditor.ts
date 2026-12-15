import { ajax } from "js-classes/ajax";
import { notification } from "js-classes/notifications";
import { X } from "lucide";

import { notifyFailure } from "../classes/feedback";
import { icon } from "../classes/icon";

import { TimeAssignmentForm, type AssignmentWithNames } from "./assignment";

type Segment = { start: string; stop: string };
type EntryDetail = AssignmentWithNames & {
    id: number;
    userName: string;
    date: string;
    segments: Segment[];
    task: string;
    lockedReason: string | null;
};

const dialog = () => document.getElementById("editEntryDialog") as HTMLDialogElement | null;

let form: TimeAssignmentForm | null = null;
let currentId = 0;
let onClose: (saved: boolean) => void = () => {};

/**
 * Dialog „Eintrag bearbeiten“: Datum, Abschnitte (Pausen = Lücken zwischen Abschnitten),
 * Beschreibung und Zuordnung. Gesperrte Einträge (fremd, übernommen) werden nur angezeigt.
 * closed bekommt mit, ob gespeichert wurde.
 */
export const openEntryEditor = async (id: number, closed: (saved: boolean) => void) => {
    const el = await prepareDialog();
    if (!el) return;

    const r = await ajax.get<EntryDetail>(`/api/v1/time-tracking/${id}`);
    if (!r.success) {
        notifyFailure(r, "Der Eintrag konnte nicht geladen werden.");
        closed(false);
        return;
    }

    currentId = id;
    onClose = closed;
    await fill(r.data);
    el.showModal();
}

/**
 * Derselbe Dialog zum Nachtragen einer vergessenen Zeit (für sich selbst): heute, ein leerer Abschnitt
 */
export const openEntryCreator = async (closed: (saved: boolean) => void) => {
    const el = await prepareDialog();
    if (!el) return;

    currentId = 0;
    onClose = closed;
    await fill({
        id: 0,
        userName: "",
        date: localDate(new Date()),
        segments: [{ start: "", stop: "" }],
        task: "",
        customerId: null,
        orderId: null,
        projectId: null,
        activityId: null,
        billable: false,
        lockedReason: null,
    });
    (document.getElementById("editEntryTitle") as HTMLElement).textContent = "Zeit nachtragen";
    (document.getElementById("editEntryOwner") as HTMLElement).textContent = "für dich, z. B. wenn der Timer vergessen wurde";
    el.showModal();
    el.querySelector<HTMLInputElement>("#editSegments [name=start]")?.focus();
}

/** Zuordnungsfelder einmalig einrichten */
const prepareDialog = async (): Promise<HTMLDialogElement | null> => {
    const el = dialog();
    if (!el) return null;

    if (form === null) {
        form = new TimeAssignmentForm(document.getElementById("editAssignment") as HTMLElement);
        await form.init();
        bindDialog(el);
    }
    return el;
}

const bindDialog = (el: HTMLDialogElement) => {
    const formEl = document.getElementById("editEntryForm") as HTMLFormElement;
    formEl.addEventListener("submit", e => {
        e.preventDefault();
        save();
    });
    document.getElementById("editEntryCancel")?.addEventListener("click", () => close(false));
    document.getElementById("editAddSegment")?.addEventListener("click", () => {
        const rows = segmentRows();
        const last = rows[rows.length - 1];
        // neuer Abschnitt beginnt dort, wo der letzte endete
        addSegmentRow({ start: last?.querySelector<HTMLInputElement>("[name=stop]")?.value ?? "", stop: "" });
        updateDuration();
    });
    // Escape schließt den Dialog ohne Speichern
    el.addEventListener("cancel", e => {
        e.preventDefault();
        close(false);
    });
}

const fill = async (entry: EntryDetail) => {
    const formEl = document.getElementById("editEntryForm") as HTMLFormElement;
    (formEl.elements.namedItem("date") as HTMLInputElement).value = entry.date;
    (formEl.elements.namedItem("task") as HTMLInputElement).value = entry.task;
    (document.getElementById("editEntryOwner") as HTMLElement).textContent = entry.userName;

    const list = document.getElementById("editSegments") as HTMLElement;
    list.replaceChildren();
    (entry.segments.length > 0 ? entry.segments : [{ start: "", stop: "" }]).forEach(addSegmentRow);
    updateDuration();

    await form?.setValue(entry);

    // gesperrt: Hinweis zeigen, alles nur lesen
    const locked = entry.lockedReason !== null;
    document.getElementById("editEntryLocked")?.classList.toggle("hidden", !locked);
    (document.getElementById("editEntryLockedText") as HTMLElement).textContent = entry.lockedReason ?? "";
    (document.getElementById("editEntryTitle") as HTMLElement).textContent = locked ? "Eintrag ansehen" : "Eintrag bearbeiten";
    formEl.querySelectorAll<HTMLInputElement | HTMLSelectElement | HTMLButtonElement>("input, select, #editAddSegment, [data-remove-segment]").forEach(control => {
        control.disabled = locked;
    });
    (document.getElementById("editEntrySave") as HTMLButtonElement).hidden = locked;
    (document.getElementById("editEntryCancel") as HTMLButtonElement).textContent = locked ? "Schließen" : "Abbrechen";
}

const addSegmentRow = (segment: Segment) => {
    const list = document.getElementById("editSegments") as HTMLElement;
    const row = document.createElement("div");
    row.className = "flex items-center gap-2";
    row.dataset.segment = "true";

    const start = timeInput("start", segment.start, "Beginn");
    const stop = timeInput("stop", segment.stop, "Ende");
    const until = document.createElement("span");
    until.textContent = "bis";
    const nextDay = document.createElement("span");
    nextDay.className = "text-xs text-text-muted";

    const remove = document.createElement("button");
    remove.type = "button";
    remove.className = "btn-ghost btn-icon btn-sm";
    remove.title = "Abschnitt entfernen";
    remove.setAttribute("aria-label", "Abschnitt entfernen");
    remove.dataset.removeSegment = "true";
    remove.append(icon(X));
    remove.addEventListener("click", () => {
        row.remove();
        updateDuration();
    });

    [start, stop].forEach(input => input.addEventListener("input", updateDuration));
    row.append(start, until, stop, nextDay, remove);
    list.append(row);
}

/** Summe der Abschnitte; „nächster Tag“, wenn ein Ende vor dem Beginn liegt (wie auf dem Server) */
const updateDuration = () => {
    let minutes = 0;
    const rows = segmentRows();
    rows.forEach(row => {
        const start = toMinutes(row.querySelector<HTMLInputElement>("[name=start]")?.value ?? "");
        const stop = toMinutes(row.querySelector<HTMLInputElement>("[name=stop]")?.value ?? "");
        const hint = row.querySelector("span.text-xs") as HTMLElement;
        if (start === null || stop === null) {
            hint.textContent = "";
            return;
        }
        const overnight = stop <= start;
        hint.textContent = overnight ? "nächster Tag" : "";
        minutes += overnight ? stop + 24 * 60 - start : stop - start;
    });
    // mit nur einem Abschnitt gibt es nichts zu entfernen
    rows.forEach(row => (row.querySelector("[data-remove-segment]") as HTMLElement).classList.toggle("invisible", rows.length === 1));

    (document.getElementById("editDuration") as HTMLElement).textContent = `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, "0")} h`;
}

const save = async () => {
    const formEl = document.getElementById("editEntryForm") as HTMLFormElement;
    const segments = segmentRows().map(row => ({
        start: row.querySelector<HTMLInputElement>("[name=start]")?.value ?? "",
        stop: row.querySelector<HTMLInputElement>("[name=stop]")?.value ?? "",
    }));
    if (segments.some(s => s.start === "" || s.stop === "")) {
        notification("Bitte bei jedem Abschnitt Beginn und Ende angeben.", "failure");
        return;
    }

    const button = document.getElementById("editEntrySave") as HTMLButtonElement;
    button.disabled = true;
    const payload = {
        date: (formEl.elements.namedItem("date") as HTMLInputElement).value,
        task: (formEl.elements.namedItem("task") as HTMLInputElement).value,
        segments,
        ...form?.getValue(),
    };
    // ohne ID: nachtragen
    const r = currentId === 0
        ? await ajax.post("/api/v1/time-tracking/entries", payload)
        : await ajax.put(`/api/v1/time-tracking/${currentId}`, payload);
    button.disabled = false;

    if (!r.success) {
        notifyFailure(r, currentId === 0 ? "Die Zeit konnte nicht nachgetragen werden." : "Der Eintrag konnte nicht gespeichert werden.");
        return;
    }
    notification("", "success");
    close(true);
}

const close = (saved: boolean) => {
    dialog()?.close();
    onClose(saved);
}

const segmentRows = () => [...document.querySelectorAll<HTMLElement>("#editSegments [data-segment]")];

const timeInput = (name: string, value: string, label: string): HTMLInputElement => {
    const input = document.createElement("input");
    input.type = "time";
    input.name = name;
    input.value = value;
    input.className = "input-primary w-28 m-0";
    input.setAttribute("aria-label", label);
    return input;
}

const toMinutes = (value: string): number | null => {
    const match = /^(\d{2}):(\d{2})$/.exec(value);
    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
}

/** JJJJ-MM-TT in lokaler Zeit */
const localDate = (date: Date): string => {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}
