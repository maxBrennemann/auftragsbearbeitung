import { format } from "date-fns";
import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings";
import { notification } from "js-classes/notifications";
import { FileText, Send } from "lucide";

import { notifyFailure } from "../classes/feedback";
import { loader } from "../classes/helpers";
import { icon } from "../classes/icon";
import { addRow, createHeader, createSumRow, createTable } from "../classes/table";
import { FunctionMap } from "../types/types";

const fnNames: FunctionMap = {};
const config = {
    show: "all",
};

fnNames.write_showDueInvoices = () => {
    config.show = config.show === "due" ? "all" : "due";
    const input = document.querySelector('[data-fun="showDueInvoices"]') as HTMLInputElement;
    const text = input.nextElementSibling?.nextElementSibling as HTMLSpanElement;
    text.innerHTML = config.show === "due" ? "Fällige Rechnungen" : "Alle offenen Rechnungen";

    createInvoiceTable();
}

const getOpenInvoiceData = async () => {
    const response = await ajax.get(`/api/v1/invoice/open?show=${config.show}`);
    return response.data.data;
}

const createInvoiceTable = async () => {
    document.getElementById("openInvoiceTable")!.innerHTML = "";
    const table = createTable("openInvoiceTable") as HTMLTableElement;
    const rate = parseInt((document.getElementById("inputVatHidden") as HTMLInputElement).value ?? "0");
    const grossLabel = rate > 0 ? `Summe (brutto, inkl. ${rate}% MwSt.)` : 'Summe (brutto)';
    const columns = [
        {
            "key": "invoice_number",
            "label": "Re-Nr."
        },
        {
            "key": "Nummer",
            "label": "Nummer"
        },
        {
            "key": "Summe",
            "label": "Summe (netto)"
        },
        {
            "key": "Summe_mwst",
            "label": grossLabel
        },
        {
            "key": "Kundennummer",
            "label": "Kdnr."
        },
        {
            "key": "Name",
            "label": "Kundenname"
        },
        {
            "key": "Bezeichnung",
            "label": "Bezeichnung"
        },
        {
            "key": "Beschreibung",
            "label": "Beschreibung"
        },
        {
            "key": "Datum",
            "label": "Auftragsdatum"
        },
        {
            "key": "Rechnungsdatum",
            "label": "Rechnungsdatum"
        },
        {
            "key": "Faelligkeitsdatum",
            "label": "Fälligkeitsdatum"
        },
        {
            "key": "Mahnstufe",
            "label": "Zuletzt gemahnt"
        },
    ];
    const columnConfig = {
        "hideOptions": ["edit", "delete", "addRow", "add", "move"],
        "hide": ["Rechnungsnummer"],
        "primaryKey": "Nummer",
        "link": "/auftrag?id=",
        "sum": [
            { "key": "Summe", "format": "EUR" },
            { "key": "Summe_mwst", "format": "EUR" },
        ],
        "styles": {
            "key": {
                "Bezeichnung": ["w-40", "truncate"],
                "Beschreibung": ["w-96", "truncate"],
                "Firmenname": ["w-40", "truncate"],
            },
        },
    };

    createHeader(columns, table, columnConfig);

    const data = await getOpenInvoiceData();
    data.forEach((row: any) => {
        addRow(row, table, columnConfig, columns);
        addReminderActions(row, table);
    });

    createSumRow(data, table, columnConfig, columns);
    pinActionsColumn(table);

    table.addEventListener("rowCheck", async (event: any) => {
        const data = event.detail;
        const id = data.Rechnungsnummer;

        if (!confirm(`Soll die Rechnung ${data.invoice_number ?? id} wirklich als bezahlt markiert werden?`)) {
            return;
        }

        const status = await ajax.post(`/api/v1/invoice/${id}/paid`, {
            "date": format(new Date(), "yyy-MM-dd"),
        });
        if (status.data.status == "success") {
            createInvoiceTable();
        }
    });
}

/* Bezeichnung wie im PDF (PaymentReminderPDF::getLevelTitle), höchstens Stufe 3 */
const reminderLabel = (lastLevel: number): string => {
    const next = Math.min(lastLevel + 1, 3);
    return next === 1 ? "Zahlungserinnerung" : next === 2 ? "1. Mahnung" : "2. Mahnung";
}

/* Die Tabelle ist breiter als der Container, die Aktionsspalte bleibt deshalb rechts angeheftet sichtbar */
const pinActionsColumn = (table: HTMLTableElement) => {
    table.querySelector("thead tr")?.lastElementChild?.classList.add("sticky", "right-0", "border-l", "border-line-soft");
}

const addReminderActions = (row: any, table: HTMLTableElement) => {
    const tbody = table.querySelector("tbody") as HTMLTableSectionElement;
    const tr = tbody.lastElementChild as HTMLTableRowElement;
    const actionsCell = tr.lastElementChild as HTMLTableCellElement;
    const invoiceId = row.Rechnungsnummer;
    const orderId = row.Nummer;
    const label = reminderLabel(parseInt(row.reminder_level ?? "0") || 0);
    actionsCell.classList.add("whitespace-nowrap", "sticky", "right-0", "bg-sheet", "border-l", "border-line-soft");

    const previewLink = document.createElement("a");
    previewLink.href = `/api/v1/invoice/${invoiceId}/reminder/pdf?orderId=${orderId}`;
    previewLink.target = "_blank";
    previewLink.title = `${label} als PDF ansehen`;
    previewLink.className = "btn-secondary btn-sm ml-1";
    previewLink.append(icon(FileText), "Vorschau");
    actionsCell.appendChild(previewLink);

    const sendBtn = document.createElement("button");
    sendBtn.title = `${label} per E-Mail an den Kunden senden`;
    sendBtn.className = "btn-primary btn-sm ml-1";
    sendBtn.append(icon(Send), `${label} senden`);
    sendBtn.addEventListener("click", async () => {
        if (!confirm(`Soll dem Kunden die ${label} zu Rechnung ${row.invoice_number ?? invoiceId} per E-Mail zugestellt werden?`)) {
            return;
        }

        sendBtn.disabled = true;
        const response = await ajax.post(`/api/v1/invoice/${invoiceId}/reminder/send`, {
            "orderId": orderId,
        });
        sendBtn.disabled = false;
        if (response.success && response.data?.status == "success") {
            notification("", "success");
            createInvoiceTable();
        } else {
            notifyFailure(response, `Die ${label} konnte nicht versendet werden.`);
        }
    });
    actionsCell.appendChild(sendBtn);
}

loader(() => {
    addBindings(fnNames);
    createInvoiceTable();
});
