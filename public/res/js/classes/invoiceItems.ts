import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings";
import { notification } from "js-classes/notifications";
import { Lock } from "lucide";

import { createPopup, closePopupFor } from "../classes/helpers";
import { getTemplate, setInpupts, clearInputs } from "../global";
import type { FunctionMap, TableHeader, TableOptions } from "../types/types";

import { DragSortManager } from "./DragSortManager";
import { notifyFailure } from "./feedback";
import { iconHtml } from "./icon";
import { renderTable, setRowEditState } from "./table";
import { initFileUploader } from "./upload";


interface ItemConfig {
    orderId: number;
    editItemId: number;
    editItemRow: HTMLTableRowElement | null;
}

interface Config {
    tableName: string;
    type: string;
    itemType: string;
    surcharge: number;
    table: HTMLTableElement | null;
    tableOptions: TableOptions;
    tableHeader: TableHeader[];
    extendedTimes: ExtendedTime[];
}

interface ExtendedTime {
    start: string;
    end: string;
    date: string;
}

const itemsConf: ItemConfig = {
    orderId: 0,
    editItemId: 0,
    editItemRow: null,
}

const config: Config = {
    tableName: "",
    type: "order",
    itemType: "time",
    surcharge: 0,
    table: null,
    tableOptions: {
        primaryKey: "id",
        hide: ["id"],
        hideOptions: ["addRow", "check"],
        styles: {
            table: {
                className: ["w-full"],
            },
            // Zahlen rechtsbündig mit gleich breiten Ziffern (tabular-nums kommt aus table.css)
            key: {
                quantity: ["text-right"],
                price: ["text-right", "whitespace-nowrap"],
                totalPrice: ["text-right", "whitespace-nowrap"],
                purchasePrice: ["text-right", "whitespace-nowrap"],
            },
            sum: {
                totalPrice: ["text-right", "whitespace-nowrap"],
            },
        },
        autoSort: true,
        sum: [
            {
                key: "totalPrice",
                format: "EUR",
            },
        ],
    },
    tableHeader: [
        {
            key: "id",
            label: "Id",
        },
        {
            key: "position",
            label: "Position",
        },
        {
            key: "name",
            label: "Bezeichnung",
        },
        {
            key: "description",
            label: "Beschreibung",
        },
        {
            key: "quantity",
            label: "Menge",
            align: "right",
        },
        {
            key: "unit",
            label: "MEH",
        },
        {
            key: "price",
            label: "Preis [€]",
            align: "right",
        },
        {
            key: "totalPrice",
            label: "Gesamt [€]",
            align: "right",
        },
        {
            key: "purchasePrice",
            label: "EK [€]",
            align: "right",
        },
    ],
    extendedTimes: [],
}

const functionNames: FunctionMap = {};

export const getItems = async (id: number, type: string = "order") => {
    let query = ``;

    switch (type) {
        case "order":
            query = `/api/v1/order-items/${id}/all`;
            break;
        case "invoice":
            query = `/api/v1/order-items/invoice/${id}/all`;
            break;
        case "offer":
            query = `/api/v1/order-items/offer/${id}/all`;
            break;
        default:
            throw new Error(`Unknown type: ${type}`);
    }

    const data = await ajax.get(query);
    return data.data;
}

export const getItemsTable = async (
    tableName: string,
    id: number,
    type: string = "order"
) => {
    const data = await getItems(id, type);

    /* the table is rendered again after every change, so an earlier one has to go first */
    const container = document.getElementById(tableName);
    container?.querySelectorAll("table").forEach(el => el.remove());

    /* abgeschlossene Angebote: Posten nur anzeigen (data-readonly aus invoiceItemsView.php) */
    const readonly = container?.dataset.readonly === "true";
    const tableOptions: TableOptions = readonly
        ? { ...config.tableOptions, hideOptions: [...config.tableOptions.hideOptions, "edit", "delete", "move", "add"] }
        : {
            ...config.tableOptions,
            /* Posten auf einer ausgestellten Rechnung (locked aus Auftrag::getOrderItems): nur noch Dateien anhängen */
            rowHideOptions: (row) => row.locked === true ? ["edit", "delete", "move"] : [],
        };

    const table = renderTable(
        tableName,
        config.tableHeader,
        data,
        tableOptions
    ) as HTMLTableElement;

    table.addEventListener("rowDelete", deleteItem as EventListener);
    table.addEventListener("rowEdit", editItem as EventListener);
    table.addEventListener("rowUpload", (e: Event) => uploadItem(e as CustomEvent));

    const tbody = table.tBodies[0];
    new DragSortManager(tbody, {
        itemSelector: "tr",
        handleSelector: ".drag-handle",
        ignoreSelector: ".empty-placeholder, .editable-row, .add-row",
        onOrderChange: (positions) => saveItemsOrder(positions.map(position => Number(position.id))),
    });

    addExtraData(data, table);
    markLockedRows(data, table);
    config.table = table;
    config.tableName = tableName;
    markEditedRow();
    return table;
}

/*
 * Der Bearbeiten-Button des gerade bearbeiteten Postens zeigt „Speichern“ (ein Klick darauf speichert).
 * Nach jedem Neuzeichnen der Tabelle und nach einem fehlgeschlagenen Speichern wird das wiederhergestellt,
 * sonst zeigt die Zeile den Stift, speichert aber beim Klick.
 */
const markEditedRow = (): void => {
    if (!config.table || itemsConf.editItemId == 0) {
        return;
    }

    const row = config.table.querySelector<HTMLTableRowElement>(`tbody tr[data-id="${itemsConf.editItemId}"]`);
    if (row) {
        setRowEditState(row, true);
    }
}

/* positions and sums depend on all rows, so the table is reloaded as a whole */
const reloadTable = async (): Promise<void> => {
    if (config.tableName === "") {
        return;
    }

    await getItemsTable(config.tableName, itemsConf.orderId, config.type);
}

/* Schloss-Symbol statt der ausgeblendeten Aktionen, mit Grund als Tooltip */
const markLockedRows = (data: any[], table: HTMLTableElement): void => {
    data.filter(entry => entry.locked === true).forEach(entry => {
        const actionsCell = table.querySelector<HTMLTableRowElement>(`tbody tr[data-id="${entry.id}"]`)?.lastElementChild;
        if (!actionsCell) {
            return;
        }

        const lock = document.createElement("span");
        lock.className = "inline-flex align-middle text-text-muted mr-1";
        lock.title = "Steht auf der ausgestellten Rechnung, nicht mehr änderbar";
        lock.innerHTML = iconHtml(Lock, { title: lock.title });
        actionsCell.prepend(lock);
    });
}

const addExtraData = (data: any[], table: HTMLTableElement): void => {
    const extraDataEls = table.querySelectorAll<HTMLButtonElement>(`button.additional-data-btn`);
    extraDataEls.forEach(el => {
        const id = el.dataset.id;
        el.addEventListener("click", () => {
            const div = document.createElement("div");
            const extraData = data.find(entry => entry.id == id);
            div.innerHTML = extraData.extraData;
            createPopup(div);
        });
    })
}

/* Art des Postens (Zeit/Leistung) über die btn-group im Formularkopf */
const selectItemTab = (target: string): void => {
    document.querySelectorAll<HTMLButtonElement>("[data-item-tab]").forEach(btn => {
        const active = btn.dataset.itemTab === target;
        btn.classList.toggle("is-active", active);
        btn.setAttribute("aria-selected", String(active));
    });

    document.querySelectorAll<HTMLElement>("[data-item-panel]").forEach(panel => {
        panel.classList.toggle("hidden", panel.id !== target);
    });

    config.itemType = target;
    updateItemSum();
}

/* beim Bearbeiten lässt sich die Art eines Postens nicht ändern */
const lockItemTabs = (locked: boolean): void => {
    document.querySelectorAll<HTMLButtonElement>("[data-item-tab]").forEach(btn => {
        btn.disabled = locked && btn.dataset.itemTab !== config.itemType;
    });
}

const initItems = (): void => {
    document.querySelectorAll<HTMLButtonElement>("[data-item-tab]").forEach(button => {
        button.addEventListener("click", () => {
            const target = button.dataset.itemTab;
            if (target) {
                selectItemTab(target);
            }
        });
    });

    /* Summe bei jeder Eingabe aktualisieren, nicht erst beim Verlassen des Feldes */
    const form = document.getElementById("showPostenAdd");
    form?.addEventListener("input", updateItemSum);
    form?.addEventListener("change", updateItemSum);
}

const getNumber = (id: string): number => {
    const value = parseFloat((document.getElementById(id) as HTMLInputElement | null)?.value ?? "");
    return isNaN(value) ? 0 : value;
}

const formatEur = (value: number): string => new Intl.NumberFormat("de-DE", {
    "style": "currency",
    "currency": "EUR",
}).format(value);

/* Vorschau der Postensumme; maßgeblich bleibt die Berechnung auf dem Server */
const updateItemSum = (): void => {
    const sumEl = document.getElementById("itemSum");
    if (!sumEl) {
        return;
    }

    let sum = config.itemType === "time"
        ? getNumber("timeInput") / 60 * getNumber("wage")
        : getNumber("anz") * getNumber("pre");

    sum *= 1 - Math.min(Math.max(getNumber("getDiscount"), 0), 100) / 100;
    if (getIsFree() === 1) {
        sum = 0;
    }

    sumEl.textContent = formatEur(sum);
}

/* Seiten wie das Angebot hängen sich hier an, um z. B. die PDF-Vorschau neu zu laden */
const notifyItemsChanged = (): void => {
    document.dispatchEvent(new CustomEvent("itemsChanged"));
}

const setFormTitle = (title: string): void => {
    (document.getElementById("itemFormTitle") as HTMLElement).textContent = title;
}

/* Varianten kommen aus dem Abschnitt „Varianten“ der Angebotsseite, der sich ohne Neuladen ändert */
const fillGroupSelect = (): void => {
    const field = document.getElementById("itemGroupField");
    const select = document.getElementById("itemGroup") as HTMLSelectElement | null;
    if (!field || !select) {
        return;
    }

    const groups = Array.from(document.querySelectorAll<HTMLInputElement>(".offerGroupList input[data-id]"));
    const selected = select.value;

    select.options.length = 1;
    groups.forEach(input => select.add(new Option(input.value, input.dataset.id)));
    select.value = groups.some(input => input.dataset.id === selected) ? selected : "0";

    field.classList.toggle("hidden", groups.length === 0);
}

const getGroupData = (): { group?: string } => {
    const select = document.getElementById("itemGroup") as HTMLSelectElement | null;
    if (config.type !== "offer" || !select) {
        return {};
    }

    return { group: select.value };
}

const setGroup = (group: number | undefined): void => {
    const select = document.getElementById("itemGroup") as HTMLSelectElement | null;
    if (select) {
        select.value = String(group ?? 0);
        if (select.selectedIndex === -1) {
            select.value = "0";
        }
    }
}

const deleteItem = (e: CustomEvent): void => {
    const data = e.detail;

    const div = document.createElement("div");
    const p = document.createElement("p");
    p.innerHTML = "Möchtest Du den Posten sicher löschen?";
    div.appendChild(p);

    const settingsContainer = createPopup(div);
    const btnDelete = document.createElement("button");

    btnDelete.addEventListener("click", () => {
        closePopupFor(settingsContainer);
        ajax.delete(`/api/v1/order-items/${data.type}/${data.id}`).then((r: any) => {
            if (!r.success || r.data?.status !== "success") {
                notifyFailure(r, "Der Posten konnte nicht gelöscht werden.");
                /* z. B. inzwischen gesperrt (Rechnung ausgestellt): aktuellen Stand mit Schloss anzeigen */
                reloadTable();
                return;
            }

            notification("", "success");
            updatePrice(r.data.price);

            if (itemsConf.editItemId == data.id) {
                closeItemsMenu();
            }

            reloadTable();
            notifyItemsChanged();
        });
    });

    btnDelete.innerHTML = "Ja";
    btnDelete.classList.add("btn-delete");
    settingsContainer.appendChild(btnDelete);
}

/* stores the order the rows were dragged into; the table is reloaded to show the new position numbers */
const saveItemsOrder = (ids: number[]): void => {
    const url = config.type === "offer"
        ? `/api/v1/order-items/offer/${itemsConf.orderId}/positions`
        : `/api/v1/order-items/${itemsConf.orderId}/positions`;

    ajax.put(url, {
        "positions": JSON.stringify(ids),
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Reihenfolge konnte nicht gespeichert werden.");
        } else {
            notification("", "success");
            notifyItemsChanged();
        }

        reloadTable();
    });
}

const uploadItem = async (e: CustomEvent) => {
    const data = e.detail;
    const uploadFile = await ajax.get(`/api/v1/template/uploadFile`, {
        "params": JSON.stringify({
            "target": "item",
        }),
    });

    const div = document.createElement("div");
    div.innerHTML = uploadFile.data.content;
    const optionsContainer = createPopup(div);
    initFileUploader({
        "item": {
            "location": `/api/v1/order-items/${data.type}/${data.id}/add-files`,
        },
    });

    div.addEventListener("fileUploaded", () => closePopupFor(optionsContainer));
}

const editItem = (e: CustomEvent): void => {
    const data = e.detail;
    const type = data.type;

    /* the row's edit button turns into a save button while the item is being edited */
    if (itemsConf.editItemId != 0 && itemsConf.editItemId == data.id) {
        saveEdit();
        return;
    }

    if (type !== "time" && type !== "service") {
        notification("Produktposten können hier nicht bearbeitet werden.", "failure");
        reloadTable();
        return;
    }

    const wasEditing = itemsConf.editItemId != 0;
    openItemsMenu();

    selectItemTab(type);
    lockItemTabs(true);
    setFormTitle(data.position ? `Posten ${data.position} bearbeiten` : "Posten bearbeiten");

    const addItem = document.querySelector("#addItem") as HTMLElement;
    const saveItem = document.querySelector("#saveItem") as HTMLElement;

    addItem.classList.add("hidden");
    saveItem.classList.remove("hidden");

    itemsConf.editItemId = data.id;
    itemsConf.editItemRow = data.row;

    /* switching from another item: its row still shows the save button */
    if (wasEditing) {
        reloadTable();
    }

    switch (type) {
        case "time":
            editTime(data.id);
            break;
        case "service":
            editService(data.id);
            break;
        case "product":
            break;
    }
}

const editTime = async (id: number) => {
    const response = await ajax.get(`/api/v1/order-items/times/${id}`);
    const data = response.data;

    /* load the stored time tracking entries, saving sends the complete list back */
    resetExtendedTimes();
    (data.timetable ?? []).forEach((entry: { from_time: number, to_time: number, date: string | null }) => {
        createTimeInputRow({
            start: minutesToTimeString(Number(entry.from_time)),
            end: minutesToTimeString(Number(entry.to_time)),
            date: entry.date ?? "",
        });
    });

    setInpupts({
        "ids": withExistingIds({
            "timeInput": data.time,
            "wage": data.wage,
            "timeDescription": data.description,
            "isFree": Number(data.notcharged) === 1,
            "addToInvoice": Number(data.isinvoice) === 1,
            "getDiscount": data.discount,
        }),
    });

    setGroup(data.group);

    /*
     * Die gespeicherte Zeit bleibt beim Öffnen stehen und wird erst neu aus den Zeiträumen berechnet,
     * wenn sie geändert werden: bei aus der Zeiterfassung übernommenen Posten ist die Zeit die
     * gerundete Gesamtdauer, die Zeiträume sind minutengenau abgeschnitten. Sonst würde schon
     * Öffnen und Speichern (z. B. nur für die Beschreibung) die abgerechnete Zeit verändern.
     */
    calculateTime(false);
}

/* setInpupts bricht bei fehlenden Feldern ab; im Angebot fehlt z. B. „Auf die Rechnung übernehmen“ */
const withExistingIds = (values: Record<string, unknown>): Record<string, unknown> => {
    return Object.fromEntries(Object.entries(values).filter(([id]) => document.getElementById(id) !== null));
}

const minutesToTimeString = (minutes: number): string => {
    const hours = Math.floor(minutes / 60).toString().padStart(2, "0");
    const rest = (minutes % 60).toString().padStart(2, "0");
    return `${hours}:${rest}`;
}

const editService = async (id: number) => {
    const response = await ajax.get(`/api/v1/order-items/services/${id}`);
    const data = response.data;
    setInpupts({
        "ids": withExistingIds({
            "selectLeistung": data.type,
            "anz": data.quantity,
            "bes": data.description,
            "ekp": data.buyingprice,
            "pre": data.price,
            "meh": data.unit,
            "isFree": Number(data.notcharged) === 1,
            "addToInvoice": Number(data.isinvoice) === 1,
            "getDiscount": data.discount,
        }),
    });

    setSurchargeFromSelect();
    setUnitLabel(data.unit ?? "");
    setGroup(data.group);
    updateItemSum();
}

const setSurchargeFromSelect = (): void => {
    const select = document.getElementById("selectLeistung") as HTMLSelectElement;
    config.surcharge = Number(select.options[select.selectedIndex]?.dataset.surcharge || 0);
    (document.getElementById("surcharge") as HTMLElement).textContent = String(config.surcharge);
}

const setUnitLabel = (unit: string): void => {
    (document.getElementById("showMeh") as HTMLElement).textContent = unit ? `in ${unit}` : "";
}

const saveEditTime = (): void => {
    const wage = getWage();
    if (wage === false) {
        markEditedRow();
        return;
    }

    const data = getTimeData(wage);
    const url = config.type === "offer"
        ? `/api/v1/order-items/offer/${itemsConf.orderId}/times/${itemsConf.editItemId}`
        : `/api/v1/order-items/${itemsConf.orderId}/times/${itemsConf.editItemId}`;

    ajax.put(url, data).then((r: any) => {
        resetTimeInputs(r);
    });
}

const saveEditService = (): void => {
    const url = config.type === "offer"
        ? `/api/v1/order-items/offer/${itemsConf.orderId}/services/${itemsConf.editItemId}`
        : `/api/v1/order-items/${itemsConf.orderId}/services/${itemsConf.editItemId}`;

    ajax.put(url, getServiceData()).then((r: any) => resetServiceInputs(r));
}

const getTimeData = (wage: number) => {
    return {
        time: (document.querySelector("#timeInput") as HTMLInputElement).value,
        wage: wage,
        description: (document.querySelector("#timeDescription") as HTMLInputElement).value,
        noPayment: getIsFree(),
        addToInvoice: getAddToInvoice(),
        discount: (document.querySelector("#getDiscount") as HTMLInputElement).value,
        /* removed rows stay in the list as empty placeholders and must not be stored */
        times: JSON.stringify(config.extendedTimes.filter(time => time.start !== time.end)),
        ...getGroupData(),
    }
}

const getServiceData = () => {
    return {
        lei: (document.querySelector("#selectLeistung") as HTMLInputElement).value,
        bes: (document.querySelector("#bes") as HTMLInputElement).value,
        ekp: (document.querySelector("#ekp") as HTMLInputElement).value,
        pre: (document.querySelector("#pre") as HTMLInputElement).value,
        meh: (document.querySelector("#meh") as HTMLInputElement).value,
        anz: (document.querySelector("#anz") as HTMLInputElement).value,
        ohneBerechnung: getIsFree(),
        addToInvoice: getAddToInvoice(),
        discount: (document.querySelector("#getDiscount") as HTMLInputElement).value,
        ...getGroupData(),
    };
}

const setWageError = (show: boolean): void => {
    const wageEl = document.getElementById("wage") as HTMLInputElement;
    document.getElementById("wageError")?.classList.toggle("hidden", !show);
    if (show) {
        wageEl.setAttribute("aria-invalid", "true");
        wageEl.focus();
    } else {
        wageEl.removeAttribute("aria-invalid");
    }
}

const getWage = (): false | number => {
    const wageEl = document.querySelector<HTMLInputElement>("#wage");
    if (!wageEl || wageEl.value === "") {
        setWageError(true);
        return false;
    }

    setWageError(false);
    return Number(wageEl.value);
}

functionNames.click_addItem = async () => {
    switch (config.itemType) {
        case "time":
            await addTime();
            break;
        case "service":
            await addService();
            break;
        case "product":
            break;
    }
}

const saveEdit = (): void => {
    switch (config.itemType) {
        case "time":
            saveEditTime();
            break;
        case "service":
            saveEditService();
            break;
        case "product":
            break;
    }
}

functionNames.click_saveEdit = saveEdit;

/* shared by add and edit, for times and services */
const handleSaveResponse = (r: any) => {
    if (!r.success || r.data?.status !== "success") {
        notifyFailure(r, "Der Posten konnte nicht gespeichert werden.");
        /* der Klick auf „Speichern“ in der Zeile hat den Button schon zurückgesetzt, bearbeitet wird aber weiter */
        markEditedRow();
        return;
    }

    notification("", "success");
    updatePrice(r.data.price);
    closeItemsMenu();
    reloadTable();
    notifyItemsChanged();
}

const resetTimeInputs = handleSaveResponse;
const resetServiceInputs = handleSaveResponse;

const resetExtendedTimes = (): void => {
    config.extendedTimes = [];
    (document.getElementById("extendedTimeInput") as HTMLElement).innerHTML = "";
    calculateTime();
}

const clearItemInputs = (): void => {
    resetExtendedTimes();
    (document.getElementById("timePeriods") as HTMLDetailsElement).open = false;

    clearInputs({ "ids": ["timeInput", "timeDescription", "bes", "meh"] });
    (document.getElementById("anz") as HTMLInputElement).value = "1";
    (document.getElementById("ekp") as HTMLInputElement).value = "0";
    (document.getElementById("pre") as HTMLInputElement).value = "0";
    (document.getElementById("getDiscount") as HTMLInputElement).value = "0";
    setUnitLabel("");

    const wage = document.getElementById("wage") as HTMLInputElement;
    wage.value = wage.defaultValue;
    setWageError(false);

    const select = document.getElementById("selectLeistung") as HTMLSelectElement;
    select.selectedIndex = 0;
    setSurchargeFromSelect();
    setGroup(0);

    (document.querySelector("#isFree") as HTMLInputElement).checked = false;
    const addToInvoice = document.querySelector<HTMLInputElement>("#addToInvoice");
    if (addToInvoice) {
        addToInvoice.checked = false;
    }

    setFormTitle("Neuer Posten");
    lockItemTabs(false);
    updateItemSum();
}

const addTime = async (): Promise<void> => {
    /* 0 ist ein gültiger Stundenlohn (z. B. aus der Zeiterfassung übernommen), nur ein leeres Feld nicht */
    const wage = getWage();
    if (wage === false) {
        return;
    }

    const data = getTimeData(wage);
    const url = config.type === "offer"
        ? `/api/v1/order-items/offer/${itemsConf.orderId}/times`
        : `/api/v1/order-items/${itemsConf.orderId}/times`;

    return ajax.post(url, data).then((r: any) => resetTimeInputs(r));
}

const addService = (): Promise<void> => {
    const url = config.type === "offer"
        ? `/api/v1/order-items/offer/${itemsConf.orderId}/services`
        : `/api/v1/order-items/${itemsConf.orderId}/services`;

    return ajax.post(url, getServiceData()).then((r: any) => resetServiceInputs(r));
}

/* bound to both "Hinzufügen" (menu closed) and "Abbrechen" (menu open) */
functionNames.click_showItemsMenu = () => {
    const itemsMenu = document.querySelector("#showPostenAdd") as HTMLElement;

    if (itemsMenu.classList.contains("hidden")) {
        openItemsMenu();
        return;
    }

    const wasEditing = itemsConf.editItemId != 0;
    closeItemsMenu();

    /* the edited row still shows the save button */
    if (wasEditing) {
        reloadTable();
    }
}

const openItemsMenu = (): void => {
    fillGroupSelect();
    (document.querySelector("#showPostenAdd") as HTMLElement).classList.remove("hidden");
    (document.querySelector("#showItemsMenu") as HTMLElement).classList.add("hidden");
    updateItemSum();
}

/* hides the form, leaves edit mode and resets the inputs for the next posten */
const closeItemsMenu = (): void => {
    (document.querySelector("#showPostenAdd") as HTMLElement).classList.add("hidden");
    (document.querySelector("#showItemsMenu") as HTMLElement).classList.remove("hidden");

    (document.querySelector("#addItem") as HTMLElement).classList.remove("hidden");
    (document.querySelector("#saveItem") as HTMLElement).classList.add("hidden");

    itemsConf.editItemRow = null;
    itemsConf.editItemId = 0;

    clearItemInputs();
}

functionNames.click_selectLeistung = setSurchargeFromSelect;

functionNames.click_calculatePrice = (): void => {
    const ekpEl = document.querySelector<HTMLInputElement>("#ekp");
    if (!ekpEl) return;
    const price = parseFloat(ekpEl.value);
    if (isNaN(price)) return;
    const newPrice = price * (1 + (config.surcharge / 100));
    (document.querySelector("#pre") as HTMLInputElement).value = newPrice.toFixed(2);
    updateItemSum();
}

functionNames.write_changeMeh = (): void => {
    setUnitLabel((document.getElementById("meh") as HTMLInputElement).value);
}

/**
* this function gets executed when the "+" button is pressed to add a new timeframe or on init
* @param {*} event this is the passed event
*/
functionNames.click_createTimeInputRow = (): void => {
    createTimeInputRow(undefined, true);
}

const createTimeInputRow = (initial: ExtendedTime = { start: "00:00", end: "00:00", date: "" }, focus: boolean = false): void => {
    const div = document.createElement("div");
    div.appendChild(getTemplate("templateTimeInput"));

    const extendedTimeInput = document.getElementById("extendedTimeInput")!;
    extendedTimeInput.appendChild(div);

    const dateInput = div.querySelector<HTMLInputElement>(".dateInput")!;
    dateInput.dataset.index = config.extendedTimes.length.toString();
    dateInput.addEventListener("change", (e) => adjustTime(e, "date"));

    const [start, end] = div.querySelectorAll<HTMLInputElement>(".timeInput");

    start.addEventListener("change", (e) => adjustTime(e, "start"), false);
    end.addEventListener("change", (e) => adjustTime(e, "end"), false);

    start.dataset.index = config.extendedTimes.length.toString();
    start.dataset.type = "start";
    end.dataset.index = config.extendedTimes.length.toString();
    end.dataset.type = "end";

    const removeBtn = div.querySelector<HTMLButtonElement>("[data-remove-time-row]")!;
    removeBtn.dataset.index = config.extendedTimes.length.toString();
    removeBtn.addEventListener("click", () => {
        div.classList.add("hidden");
        // vom Button lesen, nicht von e.target: der Klick kann auf dem Icon im Button landen
        const index = Number(removeBtn.dataset.index);
        config.extendedTimes[index] = { start: "00:00", end: "00:00", date: "" };
        calculateTime();
    }, false);

    if (initial.start !== initial.end) {
        start.value = initial.start;
        end.value = initial.end;
        dateInput.value = initial.date;

        /*
         * Aus der Zeiterfassung übernommene Abschnitte enden um Mitternacht mit 24:00, das kann ein
         * Zeitfeld nicht anzeigen. Angezeigt wird 23:59, gespeichert bleibt 24:00, bis das Feld geändert wird.
         */
        if (initial.end === "24:00") {
            end.value = "23:59";
            end.title = "bis Mitternacht (24:00)";
        }
    }

    config.extendedTimes.push({ ...initial });
    if (focus) {
        start.focus();
    }
}

const adjustTime = (e: Event, type: keyof ExtendedTime): void => {
    const target = e.target as HTMLInputElement;
    const index = Number(target.dataset.index) || 0;

    config.extendedTimes[index][type] = target.value;

    if (type === "date") {
        return;
    }

    const startEl = document.querySelector<HTMLInputElement>(`.timeInput[data-index="${index}"][data-type="start"]`)!;
    const endEl = document.querySelector<HTMLInputElement>(`.timeInput[data-index="${index}"][data-type="end"]`)!;

    const timeDiff = getTime(startEl.value, endEl.value);
    if (timeDiff < 0) {
        startEl.classList.add("bg-red-200");
        endEl.classList.add("bg-red-200");
    } else {
        startEl.classList.remove("bg-red-200");
        endEl.classList.remove("bg-red-200");
    }

    calculateTime();
}

/*
 * sobald Zeiträume erfasst sind, ergibt sich die Zeit daraus und ist nicht mehr direkt editierbar;
 * recalculate = false lässt die eingetragene Zeit stehen (beim Laden eines gespeicherten Postens)
 */
const calculateTime = (recalculate: boolean = true): void => {
    const periods = config.extendedTimes.filter(time => time.start !== time.end);
    const timeInput = document.getElementById("timeInput") as HTMLInputElement;
    const hasPeriods = periods.length > 0;

    timeInput.readOnly = hasPeriods;
    document.getElementById("timeInputHint")?.classList.toggle("hidden", !hasPeriods);
    (document.getElementById("timePeriodsCount") as HTMLElement).textContent = hasPeriods ? `(${periods.length})` : "";

    if (hasPeriods) {
        if (recalculate) {
            let minutes = 0;
            for (const time of periods) {
                const min = Math.floor(getTime(time.start, time.end) / 1000 / 60);
                if (min >= 0) minutes += min;
            }
            timeInput.value = String(minutes);
        }
        /* geöffnet lassen, damit erfasste Zeiträume sichtbar bleiben (z. B. beim Bearbeiten) */
        (document.getElementById("timePeriods") as HTMLDetailsElement).open = true;
    }

    updateItemSum();
}

const getTime = (startValue: string, endValue: string): number => {
    const [sh, sm] = startValue.split(":").map(Number);
    const [eh, em] = endValue.split(":").map(Number);

    const start = new Date();
    const end = new Date();

    start.setHours(sh, sm, 0, 0);
    end.setHours(eh, em, 0, 0);

    return (end.getTime() - start.getTime());
}

const getIsFree = (): number => {
    const isFree = document.querySelector("#isFree") as HTMLInputElement;
    const isFreeValue = isFree.checked ? 1 : 0;
    return isFreeValue;
}

/* im Angebot gibt es den Schalter nicht */
const getAddToInvoice = (): number => {
    const addToInvoice = document.querySelector<HTMLInputElement>("#addToInvoice");
    return addToInvoice?.checked ? 1 : 0;
}

const updatePrice = (price: number | null | undefined): void => {
    /* offers have no order total */
    const el = document.getElementById("totalPrice");
    if (!el || price === null || price === undefined) {
        return;
    }

    el.innerText = formatEur(price);
}

/**
 * Von außen angelegte Posten (z. B. übernommene Zeiten aus der Zeiterfassung):
 * Summe setzen, Tabelle neu laden und itemsChanged auslösen
 */
export const refreshItems = (price: number | null | undefined): void => {
    updatePrice(price);
    reloadTable();
    notifyItemsChanged();
}

export const initInvoiceItems = (orderId = 0, type: string = "order"): void => {
    itemsConf.orderId = orderId;
    config.type = type;
    addBindings(functionNames);
    initItems();
}
