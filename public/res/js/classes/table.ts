import { ajax } from "js-classes/ajax";
import { ArrowDownWideNarrow, ArrowUpDown, ArrowUpNarrowWide, Check, GripVertical, Pencil, Plus, Save, Trash2 } from "lucide";

import { loadFromLocalStorage, saveToLocalStorage } from "../global";
import type { TableHeader, TableOptions, TableRow } from "../types/types";

import { iconHtml } from "./icon";
import { tableConfig } from "./tableconfig";

/* Aufrufer setzen meist nur einen Teil der Optionen */
type Options = Partial<TableOptions>;

export type TableName = keyof typeof tableConfig;

type RowAction = "rowAdd" | "rowUpdate" | "rowEdit" | "rowDelete" | "rowCheck" | "rowMove" | "rowUpload" | "rowInsert";

interface TableOrder {
    orderBy: string | undefined;
    order: string | undefined;
}

const hidesOption = (options: Options, option: string): boolean =>
    options.hideOptions?.includes(option) === true || options.hideOptions?.includes("all") === true;

/* wie die innerHTML-Zuweisung zuvor: null wird leer, alles andere als Text */
const cellHtml = (value: unknown): string => value === null ? "" : String(value);

const tbodyOf = (table: HTMLTableElement) => table.querySelector("tbody") as HTMLTableSectionElement;

export const renderTable = (containerId: string, header: TableHeader[], data: TableRow[], options: Options = {}) => {
    const table = createTable(containerId, options);
    if (table === undefined) {
        return;
    }

    createHeader(header, table, options);
    data.forEach(row => {
        addRow(row, table, options, header);
    });

    autoSortTable(table, options);
    if ('sum' in options) {
        createSumRow(data, table, options, header);
    }

    return table;
}

const autoSortTable = (table: HTMLTableElement, options: Options) => {
    if (!options.autoSort) {
        return;
    }

    const sort: TableOrder | null = loadFromLocalStorage((table.parentElement as HTMLElement).id);
    const th = table.querySelector<HTMLTableCellElement>(`th[data-key="${sort?.orderBy}"]`);
    if (th == null) {
        return;
    }

    const sorter = th.querySelector(".sorter") as HTMLElement;
    if (sort?.orderBy === th.dataset.key) {
        th.dataset.direction = sort?.order == "asc" ? "desc" : "asc";
    }

    sortTable(table, th, sorter, options);
}

export const fetchAndRenderTable = async (containerId: string, tableName: TableName, options: Options = {}) => {
    const config = tableConfig[tableName];
    if (config == null) {
        console.warn(`No table config found for ${tableName}`);
        return;
    }

    const conditions = options.conditions ?? {}
    const response = await ajax.get<TableRow[]>(`/api/v1/tables/${tableName}`, {
        "conditions": JSON.stringify(conditions),
        ...options.joins
    });
    if (!response.success) {
        console.warn(`Could not load table ${tableName}: ${response.error}`);
        return;
    }

    if (!options.primaryKey) {
        options.primaryKey = config.primaryKey;
    }

    return renderTable(containerId, config.columns, response.data, options);
}

export const createTable = (containerId: string, options: Options = {}) => {
    const container = document.getElementById(containerId);
    if (container == null) {
        return;
    }

    const table = document.createElement("table");
    const thead = document.createElement("thead");
    const tbody = document.createElement("tbody");

    table.appendChild(thead);
    table.appendChild(tbody);
    container.appendChild(table);

    const cssClasses = options.styles?.table?.className;
    if (cssClasses) {
        /* Kopie statt push, sonst wächst das Klassen-Array des Aufrufers bei jedem Rendern */
        table.className = [...cssClasses, "shadow-sm"].join(" ");
    }

    return table;
}

export const createHeader = (header: TableHeader[], table: HTMLTableElement, options: Options = {}) => {
    const thead = table.querySelector("thead") as HTMLTableSectionElement;
    const row = document.createElement("tr");

    let className = "cursor-pointer";
    if (options.styles?.thead?.className) {
        className += " " + options.styles.thead.className.join(" ");
    }

    let count = 0;
    header.forEach(header => {
        if (options.hide?.includes(header.key)) {
            return;
        }
        count++;

        const th = document.createElement("th");
        th.className = className;
        if (header.align === "right") {
            th.classList.add("text-right");
        }
        th.dataset.key = header.key;
        th.dataset.sort = "none";

        const innerSpan = document.createElement("span");
        innerSpan.textContent = header.label;
        innerSpan.className = "inline-flex items-center";
        th.appendChild(innerSpan);

        const sorter = document.createElement("span");
        sorter.className = "inline-flex ml-1 sorter";
        sorter.innerHTML = getSortNone();
        innerSpan.appendChild(sorter);

        th.addEventListener("click", () => {
            const data = sortTable(table, th, sorter, options);
            saveToLocalStorage(data.containerId, data.tableOrder);
        });

        row.appendChild(th);
    });

    if (!options.hideOptions?.includes("all")) {
        const actionsTh = document.createElement("th");
        actionsTh.className = className;
        actionsTh.textContent = "Aktionen";
        row.appendChild(actionsTh);
        count++;
    }

    thead.appendChild(row);

    createPlaceholderRow(count, table);

    if (!hidesOption(options, "addRow")) {
        createAddRow(count, header, table, options);
    }
}

const createPlaceholderRow = (count: number, table: HTMLTableElement) => {
    const row = document.createElement("tr");
    row.className = "empty-placeholder";
    const cell = document.createElement("td");
    cell.colSpan = count;
    cell.style.textAlign = "center";
    cell.textContent = "Keine Daten verfügbar.";
    row.appendChild(cell);
    tbodyOf(table).appendChild(row);
}

const createAddRow = (count: number, header: TableHeader[], table: HTMLTableElement, options: Options = {}) => {
    const row = document.createElement("tr");
    row.className = "add-row";
    const cell = document.createElement("td");
    cell.colSpan = count;
    cell.style.textAlign = "center";

    const container = document.createElement("div");
    container.className = "inline-flex cursor-pointer";
    container.title = "Neuen Eintrag hinzufügen";

    const btn = document.createElement("button");
    btn.dataset.status = "add";
    btn.className = "btn-secondary btn-sm";
    const btnSpan = document.createElement("span");
    btnSpan.innerHTML = getAddBtn();
    btnSpan.className = "inline-flex";
    btn.appendChild(btnSpan);

    const text = document.createElement("span");
    text.textContent = "Neuer Eintrag";
    btn.appendChild(text);

    btn.addEventListener("click", () => {
        switch (btn.dataset.status) {
            case "add":
                btnSpan.innerHTML = getSaveBtn();
                text.textContent = "Speichern";
                addEditableRow(header, table, options);
                btn.dataset.status = "save";
                break;
            case "save":
                btnSpan.innerHTML = getAddBtn();
                text.textContent = "Neuer Eintrag";
                dispatchActionEvent("rowInsert", {}, table);
                btn.dataset.status = "add";
                break;
        }
    });

    container.appendChild(btn);
    cell.appendChild(container);
    row.appendChild(cell);
    tbodyOf(table).appendChild(row);
}

/* "1.234,56 €" → 1234.56; Zahlen bleiben unverändert */
const parseAmount = (value: unknown): number => {
    if (typeof value !== "string") {
        return parseFloat(String(value));
    }

    const cleaned = value.replace(/[^\d,.-]/g, "").trim();
    return parseFloat(cleaned.includes(",")
        ? cleaned.replace(/\./g, "").replace(",", ".")
        : cleaned);
}

export const createSumRow = (data: TableRow[], table: HTMLTableElement, options: Options = {}, header: TableHeader[] = []) => {
    const tfoot = document.createElement("tfoot");
    const tr = document.createElement("tr");
    const sumUp = options.sum ?? [];
    const results: Record<string, number> = {};

    data.forEach(row => {
        sumUp.forEach(el => {
            results[el.key] ??= 0;

            const result = parseAmount(row[el.key]);
            if (!isNaN(result)) {
                results[el.key] += result;
            }
        });
    });

    header.forEach(el => {
        if (options.hide?.includes(el.key)) {
            return;
        }
        const td = document.createElement("td");

        const sumClasses = options.styles?.sum?.[el.key];
        td.className = sumClasses ? sumClasses.join(" ").trim() : "";

        const sumBy = sumUp.find(val => val.key === el.key);
        if (sumBy) {
            if (sumBy.format) {
                td.innerHTML = String(format(results[el.key] ?? 0, sumBy.format));
            } else {
                td.innerHTML = String(results[el.key] ?? "");
            }
        }

        tr.appendChild(td);
    });

    if (!options.hideOptions?.includes("all")) {
        const td = document.createElement("td");
        tr.appendChild(td);
    }

    tfoot.appendChild(tr);
    table.appendChild(tfoot);
}

/* Zellen und Aktionsbuttons einer Zeile aufbauen (für neue und aktualisierte Zeilen) */
const fillRow = (data: TableRow, table: HTMLTableElement, row: HTMLTableRowElement, options: Options, header: TableHeader[]) => {
    const primaryKey = options.primaryKey;
    if (primaryKey !== undefined && Object.keys(data).includes(primaryKey)) {
        row.dataset.id = String(data[primaryKey]);
    }

    const orderedKeys = header.length > 0 ? header.map(h => h.key) : Object.keys(data);
    orderedKeys.forEach(key => {
        if (options.hide?.includes(key)) {
            return;
        }

        const cssClasses = options.styles?.key?.[key] ?? [];
        const cell = document.createElement("td");
        if (options.link) {
            const id = primaryKey === undefined ? undefined : data[primaryKey];
            cell.innerHTML = `<a href="${options.link}${id}">${data[key]}</a>`;
            const a = cell.querySelector("a") as HTMLAnchorElement;
            a.className = cssClasses.join(" ") + " cursor-pointer";
            row.appendChild(cell);
            return;
        }

        cell.className = cssClasses.join(" ");
        cell.innerHTML = cellHtml(data[key]);
        row.appendChild(cell);
    });

    const actionsCell = document.createElement("td");

    const rowHidden = options.rowHideOptions?.(data) ?? [];
    const rowOptions: Options = rowHidden.length > 0
        ? { ...options, hideOptions: [...(options.hideOptions ?? []), ...rowHidden] }
        : options;

    addEditBtn(data, table, row, actionsCell, rowOptions);
    addActionBtn("delete", "rowDelete", getDeleteBtn(), "Löschen", "ml-1 text-danger", data, table, row, actionsCell, rowOptions);
    addActionBtn("check", "rowCheck", getCheckBtn(), "Erledigt", "ml-1 text-ok", data, table, row, actionsCell, rowOptions);
    addActionBtn("move", "rowMove", getMoveBtn(), "Bewegen", "ml-1 drag-handle cursor-grab", data, table, row, actionsCell, rowOptions);
    addActionBtn("add", "rowUpload", getAddBtn(), "Hinzufügen", "ml-1", data, table, row, actionsCell, rowOptions);

    if (!options.hideOptions?.includes("all")) {
        row.appendChild(actionsCell);
    }
}

export const addRow = (data: TableRow, table: HTMLTableElement, options: Options = {}, header: TableHeader[] = []) => {
    const row = document.createElement("tr");

    if (Object.keys(data).length !== 0) {
        clearTable(table);
    }

    fillRow(data, table, row, options, header);

    dispatchActionEvent("rowAdd", data, table, { row });
    tbodyOf(table).appendChild(row);
}

export const updateRow = (data: TableRow, table: HTMLTableElement, row: HTMLTableRowElement | null, options: Options = {}, header: TableHeader[] = []) => {
    if (!row) return console.warn("updateRow: row not found");

    row.replaceChildren();
    fillRow(data, table, row, options, header);

    dispatchActionEvent("rowUpdate", data, table, { row });
}

const addEditBtn = (data: TableRow, table: HTMLTableElement, row: HTMLTableRowElement, actionsCell: HTMLTableCellElement, options: Options) => {
    if (hidesOption(options, "edit")) {
        return;
    }

    const editBtn = document.createElement("button");
    editBtn.innerHTML = getEditBtn();
    editBtn.title = "Bearbeiten";
    editBtn.className = "btn-ghost btn-icon btn-sm";
    editBtn.dataset.status = "edit";
    editBtn.addEventListener("click", () => {
        dispatchActionEvent("rowEdit", data, table, { row });

        switch (editBtn.dataset.status) {
            case "edit":
                editBtn.innerHTML = getSaveBtn();
                editBtn.dataset.status = "save";
                break;
            case "save":
                editBtn.innerHTML = getEditBtn();
                editBtn.dataset.status = "edit";
                break;
        }
    });

    actionsCell.appendChild(editBtn);
}

/* zeigt am Bearbeiten-Button einer Zeile, ob sie gerade bearbeitet wird (Speichern) oder nicht (Bearbeiten) */
export const setRowEditState = (row: HTMLTableRowElement, editing: boolean): void => {
    const editBtn = row.querySelector<HTMLButtonElement>("button[data-status]");
    if (!editBtn) {
        return;
    }

    editBtn.innerHTML = editing ? getSaveBtn() : getEditBtn();
    editBtn.dataset.status = editing ? "save" : "edit";
}

/* Button, der beim Klick nur ein Event an der Tabelle auslöst (Löschen, Erledigt, Bewegen, Hinzufügen) */
const addActionBtn = (
    option: string,
    action: RowAction,
    icon: string,
    title: string,
    extraClasses: string,
    data: TableRow,
    table: HTMLTableElement,
    row: HTMLTableRowElement,
    actionsCell: HTMLTableCellElement,
    options: Options,
) => {
    if (hidesOption(options, option)) {
        return;
    }

    const btn = document.createElement("button");
    btn.innerHTML = icon;
    btn.title = title;
    btn.className = `btn-ghost btn-icon btn-sm ${extraClasses}`;
    btn.addEventListener("click", () => {
        dispatchActionEvent(action, data, table, { row });
    });

    actionsCell.appendChild(btn);
}

export const clearRows = (table: HTMLTableElement) => {
    tbodyOf(table).querySelectorAll("tr").forEach(row => {
        row.remove();
    });

    const headerRow = table.querySelector("thead tr");
    createPlaceholderRow(headerRow?.children.length ?? 0, table);
}

const addEditableRow = (headers: TableHeader[], table: HTMLTableElement, options: Options = {}) => {
    const tbody = tbodyOf(table);
    if (tbody.lastChild == null) {
        return;
    }

    const tr = document.createElement("tr");
    tr.className = "editable-row";
    headers.forEach(header => {
        const key = header.key;

        if (options.hide?.includes(key)) {
            return;
        }

        const td = document.createElement("td");

        if (key !== options.primaryKey) {
            td.contentEditable = "true";
        }

        td.dataset.key = key;
        tr.appendChild(td);
    });

    if (!options.hideOptions?.includes("all")) {
        const td = document.createElement("td");
        tr.appendChild(td);
    }

    tbody.appendChild(tr);
}

const dispatchActionEvent = (actionType: RowAction, rowData: TableRow, table: HTMLTableElement, extra: { row?: HTMLTableRowElement } = {}) => {
    const event = new CustomEvent(actionType, {
        detail: { ...rowData, ...extra },
        bubbles: true,
    });

    table.dispatchEvent(event);
}

const sortTable = (table: HTMLTableElement, th: HTMLTableCellElement, sorter: HTMLElement, options: Options) => {
    const skipFirstRow = !hidesOption(options, "addRow");

    const index = Array.from((th.parentElement as HTMLElement).children).indexOf(th);
    const rows = table.querySelectorAll<HTMLTableRowElement>(skipFirstRow ? "tbody tr:nth-child(n+2)" : "tbody tr");
    const tbody = tbodyOf(table);

    const ascending = toggleSortDirection(th, sorter);

    Array.from(rows)
        .sort(comparer(index, ascending, !options.link))
        .forEach(tr => {
            tbody.appendChild(tr);
        });

    resetTableHeaders(table, th);
    const tableOrder: TableOrder = {
        orderBy: th.dataset.key,
        order: th.dataset.direction,
    };

    return {
        "containerId": (table.parentElement as HTMLElement).id,
        "tableOrder": tableOrder,
    };
}

/** schaltet die Sortierrichtung der Spalte um; true = aufsteigend */
const toggleSortDirection = (th: HTMLTableCellElement, sorter: HTMLElement): boolean => {
    const ascending = th.dataset.direction != "asc";
    th.dataset.direction = ascending ? "asc" : "desc";
    sorter.innerHTML = ascending ? getSortDesc() : getSortAsc();

    th.classList.add("is-sorted");
    return ascending;
}

const resetTableHeaders = (table: HTMLTableElement, th: HTMLTableCellElement) => {
    table.querySelectorAll<HTMLTableCellElement>("thead th").forEach(currentTh => {
        if (currentTh === th) {
            return;
        }
        currentTh.dataset.direction = "";
        const sorter = currentTh.querySelector(".sorter");
        if (sorter == null) {
            return;
        }
        currentTh.classList.remove("is-sorted");
        sorter.innerHTML = getSortNone();
    });
}

const getCellValue = (tr: HTMLTableRowElement, idx: number, isLink: boolean): string => {
    const cell = tr.children[idx] as HTMLElement;
    if (isLink) {
        const a = cell.querySelector("a");
        if (a != null) {
            return a.innerText || (a.textContent ?? "");
        }
    }
    return cell.innerText || (cell.textContent ?? "");
}

const GERMAN_DATE_REGEX = /^\s*(\d{1,2})\.(\d{1,2})\.(\d{4})(?:[,\s]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?\s*$/;

/**
 * Parses German dates (DD.MM.YYYY, optionally followed by " HH:MM" or " HH:MM:SS",
 * the separator may also be ", ") into a sortable timestamp. Returns null for anything else.
 */
const parseGermanDate = (value: string): number | null => {
    const match = GERMAN_DATE_REGEX.exec(value);
    if (match == null) {
        return null;
    }

    const [, day, month, year, hours, minutes, seconds] = match;
    const date = new Date(
        Number(year),
        Number(month) - 1,
        Number(day),
        Number(hours ?? 0),
        Number(minutes ?? 0),
        Number(seconds ?? 0),
    );

    return Number.isNaN(date.getTime()) ? null : date.getTime();
}

/* chronologisch bei deutschen Datumsangaben, numerisch bei Zahlen, sonst alphabetisch */
const compareValues = (v1: string, v2: string): number => {
    const d1 = parseGermanDate(v1);
    const d2 = parseGermanDate(v2);
    if (d1 !== null && d2 !== null) {
        return d1 - d2;
    }

    // empty date placeholders ("-" or "") sort before real dates, keeping the order consistent
    const isPlaceholder = (v: string) => v.trim() === "" || v.trim() === "-";
    if (d1 !== null && isPlaceholder(v2)) {
        return 1;
    }
    if (d2 !== null && isPlaceholder(v1)) {
        return -1;
    }

    return v1 !== '' && v2 !== '' && !isNaN(Number(v1)) && !isNaN(Number(v2))
        ? Number(v1) - Number(v2)
        : v1.localeCompare(v2);
}

const comparer = (idx: number, asc: boolean, isLink: boolean) => (a: HTMLTableRowElement, b: HTMLTableRowElement) =>
    compareValues(getCellValue(asc ? a : b, idx, isLink), getCellValue(asc ? b : a, idx, isLink));

const clearTable = (table: HTMLTableElement) => {
    const tbody = tbodyOf(table);

    const placeholderRow = table.querySelector("tr.empty-placeholder");
    if (placeholderRow) {
        tbody.removeChild(placeholderRow);
    }

    const editableRow = table.querySelector("tr.editable-row");
    if (editableRow) {
        tbody.removeChild(editableRow);
    }
}

const format = (value: number, format: string): string | number => {
    switch (format) {
        case "EUR":
            return new Intl.NumberFormat("de-DE", {
                "style": "currency",
                "currency": "EUR"
            }).format(value);
    }
    return value;
}

const getEditBtn = () => iconHtml(Pencil, { title: "Bearbeiten" });

const getDeleteBtn = () => iconHtml(Trash2, { title: "Löschen" });

const getAddBtn = () => iconHtml(Plus, { title: "Hinzufügen" });

const getCheckBtn = () => iconHtml(Check, { title: "Erledigt" });

const getSaveBtn = () => iconHtml(Save, { title: "Speichern" });

const getMoveBtn = () => iconHtml(GripVertical, { title: "Verschieben" });

const getSortAsc = () => iconHtml(ArrowUpNarrowWide, { size: 12, title: "Aufsteigend sortiert" });

const getSortDesc = () => iconHtml(ArrowDownWideNarrow, { size: 12, title: "Absteigend sortiert" });

const getSortNone = () => iconHtml(ArrowUpDown, { size: 12, className: "opacity-40", title: "Unsortiert" });
