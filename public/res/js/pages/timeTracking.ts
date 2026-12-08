import { ajax, type AjaxResponse } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { Pause, Play } from "lucide";

import { notifyFailure } from "../classes/feedback";
import { loader } from "../classes/helpers";
import { icon } from "../classes/icon";
import { addRow, clearRows, renderTable } from "../classes/table";
import { type ActiveTimer, formatDuration, getActiveTimer, getElapsedMs, loadActiveTimer, onTimerChange, refreshActiveTimer, setActiveTimer } from "../classes/timetracking";
import { TimeAssignmentForm } from "../timetracking/assignment";
import { FunctionMap } from "../types/types";
import { Url } from "../utils/url";

const fnNames = {} as FunctionMap;

const refs = {
    askTask: document.getElementById("askTask") as HTMLElement,
    getTask: document.getElementById("getTask") as HTMLInputElement,
    startStopChecked: document.getElementById("startStopChecked") as HTMLInputElement,
    updateStartStopName: document.getElementById("updateStartStopName") as HTMLSpanElement,
    timerElapsed: document.getElementById("timerElapsed") as HTMLSpanElement,
    pauseCurrentTracking: document.getElementById("pauseCurrentTracking") as HTMLButtonElement,
    pauseLabel: document.getElementById("pauseLabel") as HTMLSpanElement,
    cancelCurrentTracking: document.getElementById("cancelCurrentTracking") as HTMLButtonElement,
};

/** während einer Anfrage sind die Bedienelemente gesperrt, damit nichts doppelt abgeschickt wird */
let busy = false;

const assignment = new TimeAssignmentForm();

const init = async () => {
    addBindings(fnNames);

    onTimerChange(renderControls);
    onTimerChange(timer => assignment.showTimer(timer));
    renderControls(getActiveTimer());
    await assignment.init();
    loadActiveTimer();

    refs.getTask.addEventListener("keydown", e => {
        if (e.key == "Enter") {
            fnNames.click_sendTimeTracking();
        }
    });

    getTimeTrackingEntries();
}

const renderControls = (timer: ActiveTimer) => {
    const active = timer !== null;
    const paused = timer?.status === "paused";

    refs.startStopChecked.checked = active;
    refs.startStopChecked.disabled = busy;
    refs.updateStartStopName.textContent = active ? "stoppen" : "starten";
    refs.timerElapsed.textContent = formatDuration(getElapsedMs());
    refs.timerElapsed.classList.toggle("text-text-muted", !active || paused);

    // Der Zustand steckt in disabled; das Aussehen kommt aus btn-secondary:disabled
    refs.pauseCurrentTracking.disabled = !active || busy;
    refs.cancelCurrentTracking.disabled = !active || busy;

    const label = paused ? "Fortsetzen" : "Pausieren";
    if (refs.pauseLabel.textContent !== label) {
        refs.pauseLabel.textContent = label;
        refs.pauseCurrentTracking.querySelector("svg")?.replaceWith(icon(paused ? Play : Pause));
    }
}

/** führt eine Timer-Aktion aus; bei Fehlern Meldung, der Stand bleibt dann wie er war */
const runAction = async <T,>(request: () => Promise<AjaxResponse<T>>, failure: string): Promise<T | null> => {
    if (busy) return null;
    busy = true;
    renderControls(getActiveTimer());

    const r = await request();

    busy = false;
    renderControls(getActiveTimer());

    if (!r.success) {
        notifyFailure(r, failure);
        // 404/409: der Timer wurde woanders geändert (anderes Gerät/Tab), also neu laden
        if (r.status === 404 || r.status === 409) {
            refreshActiveTimer();
        }
        return null;
    }
    return r.data;
}

const openTaskDialog = () => {
    refs.askTask.classList.add("flex");
    refs.askTask.classList.remove("hidden");
    refs.getTask.focus();
}

const closeTaskDialog = () => {
    refs.askTask.classList.remove("flex");
    refs.askTask.classList.add("hidden");
}

fnNames.click_startStopTime = async () => {
    const timer = getActiveTimer();

    if (timer === null) {
        const data = await runAction(
            () => ajax.post<{ timer: ActiveTimer }>("/api/v1/time-tracking/start", assignment.getValue()),
            "Die Zeiterfassung konnte nicht gestartet werden.",
        );
        if (data) setActiveTimer(data.timer);
        return;
    }

    // Stoppen erst nach der Beschreibung; bis dahin läuft der Timer weiter
    renderControls(timer);
    openTaskDialog();
}

fnNames.click_sendTimeTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) {
        closeTaskDialog();
        return;
    }

    const data = await runAction(
        () => ajax.post<{ entry: Record<string, string> | null }>(`/api/v1/time-tracking/${timer.id}/stop`, {
            task: refs.getTask.value,
        }),
        "Die Zeit konnte nicht gespeichert werden.",
    );
    if (!data) return;

    setActiveTimer(null);
    refs.getTask.value = "";
    closeTaskDialog();

    const table = document.querySelector("#timeTrackingTable table");
    if (data.entry && table) {
        addRow(data.entry, table, {
            "hide": ["id"],
            "hideOptions": ["addRow", "check", "move", "add"],
        });
    }
}

fnNames.click_cancelTimeTracking = () => {
    closeTaskDialog();
}

fnNames.click_cancelCurrentTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) return;

    if (!(confirm("Willst du die aktuelle Erfassung abbrechen? Die erfasste Zeit wird verworfen."))) {
        return;
    }

    const data = await runAction(
        () => ajax.post(`/api/v1/time-tracking/${timer.id}/cancel`),
        "Die Zeiterfassung konnte nicht abgebrochen werden.",
    );
    if (data) setActiveTimer(null);
}

fnNames.click_pauseCurrentTracking = async () => {
    const timer = getActiveTimer();
    if (timer === null) return;

    const action = timer.status === "paused" ? "resume" : "pause";
    const data = await runAction(
        () => ajax.post<{ timer: ActiveTimer }>(`/api/v1/time-tracking/${timer.id}/${action}`),
        action === "pause" ? "Die Zeiterfassung konnte nicht pausiert werden." : "Die Zeiterfassung konnte nicht fortgesetzt werden.",
    );
    if (data) setActiveTimer(data.timer);
}

fnNames.write_selectDates = () => {
    const dateInputs = document.querySelectorAll(".timeDates") as NodeListOf<HTMLInputElement>;
    const startDate = dateInputs[0].value;
    const stopDate = dateInputs[1].value;

    Url.updateQuery({
        "start": startDate,
        "stop": stopDate,
    });

    updateTable({
        "start": startDate,
        "stop": stopDate,
    });
}

fnNames.click_selectEntries = async (e) => {
    const el = e.currentTarget;
    const value = el.dataset.value;

    // gewählten Zeitraum in der Button-Gruppe markieren
    document.querySelectorAll<HTMLButtonElement>('[data-fun="selectEntries"]').forEach(btn => {
        btn.classList.toggle("is-active", btn === el);
        btn.setAttribute("aria-pressed", String(btn === el));
    });

    const options = {
        "start": "",
        "stop": "",
    };
    const today = new Date().toISOString().slice(0, 10);

    switch (value) {
        case "all":
            break;
        case "today":
            options.start = today;
            options.stop = today;
            break;
        case "week":
            options.start = getFirstDayOfWeek();
            options.stop = today;
            break;
        case "month":
            options.start = getFirstDayOfMonth();
            options.stop = today;
            break;
    }

    Url.updateQuery({
        "start": options.start,
        "stop": options.stop,
    });

    updateTable(options);
}

const updateTable = async (options: any) => {
    const data = await ajax.get(`/api/v1/time-tracking/current-user`, options);
    const table = document.getElementById("timeTrackingTable");
    clearRows(table);
    const columnConfig = {
        "hide": ["id"],
        "hideOptions": ["addRow", "check", "move", "add"],
    };
    data.data.forEach((row: any) => {
        addRow(row, table, columnConfig);
    });
}

const getFirstDayOfWeek = (date = new Date()) => {
    const dayOfWeek = date.getDay();
    const firstDay = new Date(date);
    firstDay.setDate(date.getDate() - dayOfWeek + (dayOfWeek === 0 ? -6 : 1));
    return firstDay.toISOString().split('T')[0];
}

const getFirstDayOfMonth = (date = new Date()) => {
    const day = new Date(date.getFullYear(), date.getMonth(), 1);
    return day.toISOString().split("T")[0];
}

const getTimeTrackingEntries = async () => {
    const data = await ajax.get(`/api/v1/time-tracking/current-user`);
    const headers = [
        {
            "key": "start",
            "label": "Beginn",
        },
        {
            "key": "stop",
            "label": "Ende",
        },
        {
            "key": "time",
            "label": "Zeit",
        },
        {
            "key": "date",
            "label": "Datum",
        },
        {
            "key": "assignment",
            "label": "Zuordnung",
        },
        {
            "key": "activity",
            "label": "Tätigkeit",
        },
        {
            "key": "billable",
            "label": "Abrechenbar",
        },
        {
            "key": "task",
            "label": "Aufgabe",
        },
        {
            "key": "edit",
            "label": "Bearbeitungsnotiz",
        },
    ];
    const options = {
        "hide": ["id"],
        "hideOptions": ["addRow", "check", "move", "add"],
    };
    const timeTrackingTable = renderTable("timeTrackingTable", headers, data.data, options);

    if (!timeTrackingTable) {
        return;
    }

    timeTrackingTable.addEventListener("rowDelete", async (event: any) => {
        const data = event.detail;
        const id = data.id;

        const status = await ajax.delete(`/api/v1/time-tracking/${id}`);
        if (status.data.message == "OK") {
            data.row.remove();
        }
    });
}

loader(init);
