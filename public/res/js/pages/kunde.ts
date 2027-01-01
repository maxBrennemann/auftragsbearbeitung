//@ts-nocheck

import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification } from "js-classes/notifications";

import { notifyFailure } from "../classes/feedback";
import { addRow, createHeader, createTable, fetchAndRenderTable, renderTable, setRowEditState } from "../classes/table";
import { tableConfig } from "../classes/tableconfig";

const customerData = {
    id: document.getElementById("idCustomer")?.value ?? 0,
};

const fnNames = {};

const init = () => {
    if (customerData.id == 0) {
        return;
    }

    addBindings(fnNames);
    addressTable();
    colorTable();
    contactPersonTable();
    vehiclesTable();
}

fnNames.click_createNewOrder = () => {
    const link = `/neuer-auftrag?id=${customerData.id}`;
    const linkEl = document.createElement("a");
    linkEl.href = link;
    linkEl.click();
}

fnNames.click_deleteCustomer = () => {
    if (!confirm("Möchten Sie den Kunden wirklich löschen? Alle verbundenen Aufträge und Daten werden gelöscht.")) {
        return;
    }

    ajax.delete(`/api/v1/customer/${customerData.id}/`).then(() => {
        window.location.href = "/kunde";
    });
}

fnNames.click_rearchive = async e => {
    const target = e.currentTarget;
    const id = target.dataset.orderId;
    const response = await ajax.put(`/api/v1/order/${id}/archive`, {
        "status": "unarchive",
    });

    if (response.data.status == "success") {
        notification("", "success");

        const orderCard = target.closest(".orderCard");
        const options = orderCard.querySelectorAll(".orderOptions");
        const orderDisabled = orderCard.querySelector(".orderDisabled");

        options.forEach(option => {
            option.parentNode.removeChild(option);
        })

        orderDisabled.parentNode.removeChild(orderDisabled);
    }
}

fnNames.click_saveCustomerData = () => {
    ajax.put(`/api/v1/customer/${customerData.id}`, {
        "prename": document.getElementById("prename").value,
        "lastname": document.getElementById("lastname").value,
        "companyname": document.getElementById("companyname").value,
        "email": document.getElementById("email").value,
        "invoiceEmail": document.getElementById("invoiceEmail").value,
        "website": document.getElementById("website").value,
        "phoneLandline": document.getElementById("phoneLandline").value,
        "phoneMobile": document.getElementById("phoneMobile").value,
        "fax": document.getElementById("fax").value,
    }).then(r => {
        if (r.data.message == "OK") {
            notification("", "success");
            // gespeicherter Stand ist der neue Ausgangspunkt für „Änderungen verwerfen“
            document.querySelectorAll("#showKundendaten input[data-initial]").forEach(input => {
                input.dataset.initial = input.value;
            });
        }
    });
}

fnNames.click_showAllOrders = () => {
    document.getElementById("orderCards")?.classList.remove("cards-collapsed");
    document.getElementById("showAllOrders")?.classList.add("hidden");
}

fnNames.click_resetCustomerData = () => {
    document.querySelectorAll("#showKundendaten input[data-initial]").forEach(input => {
        input.value = input.dataset.initial ?? "";
    });
}

fnNames.write_setCustomerNote = async e => {
    const value = e.currentTarget.value;
    const r = await ajax.put(`/api/v1/customer/${customerData.id}/note`, {
        "note": value,
    });
    if (r.data.message == "OK") {
        notification("", "success");
    }
}

fnNames.click_mergeCustomer = () => {
    
}

const vehiclesTable = async () => {
    const table = createTable("vehiclesTable");
    const config = tableConfig["fahrzeuge"];
    const columnConfig = {
        "hide": ["Kundennummer"],
        "hideOptions": ["all"],
        "primaryKey": "Nummer",
        "link": "/fahrzeug?id=",
    };

    createHeader(config.columns, table, columnConfig);

    const conditions = JSON.stringify({
        "Kundennummer": customerData.id,
    });
    const data = await ajax.get(`/api/v1/tables/fahrzeuge`, {
        "conditions": conditions,
    });

    data.data.forEach(row => {
        addRow(row, table, columnConfig);
    });
}

const contactPersonTable = async () => {
    const table = createTable("contactPersonTable");
    const config = tableConfig["ansprechpartner"];
    const columnConfig = {
        "hide": ["Nummer", "Kundennummer"],
        "hideOptions": ["check", "add", "move"],
    };

    createHeader(config.columns, table, columnConfig);

    const conditions = JSON.stringify({
        "Kundennummer": customerData.id,
    });
    const data = await ajax.get(`/api/v1/tables/ansprechpartner`, {
        "conditions": conditions,
    });

    data.data.forEach(row => {
        addRow(row, table, columnConfig);
    });

    table.addEventListener("rowInsert", () => addContactPerson(table, columnConfig));
    table.addEventListener("rowDelete", (event) => {
        const data = event.detail;
        const id = data.Nummer;

        const conditions = JSON.stringify({
            "Nummer": id,
        });
        ajax.delete(`/api/v1/tables/ansprechpartner`, {
            "conditions": conditions,
            "customerId": customerData.id,
        });
    });
}

const addContactPerson = async (table, options) => {
    const lastRow = table.querySelector("tbody").lastChild.children;
    const data = {};
    Array.from(lastRow).forEach(el => {
        const key = el.dataset.key;
        if (key == undefined) {
            return;
        }
        const value = el.innerHTML;
        data[key] = value;
    });
    data["Kundennummer"] = customerData.id;

    const response = await ajax.post(`/api/v1/tables/ansprechpartner`, {
        "conditions": JSON.stringify(data),
    });
    for (var i in response.data) {
        data[i] = response.data[i];
    }
    addRow(data, table, options);
}

const addressTable = async () => {
    const options = {
        "conditions": {
            "id_customer": customerData.id,
        },
        "hide": ["id", "id_customer"],
        "hideOptions": ["check", "add", "move"],
    };
    const table = await fetchAndRenderTable("addressTable", "address", options);
    table.addEventListener("rowInsert", () => addAddress(table, options));
    table.addEventListener("rowEdit", e => editAddress(e.detail, options));
}

/*
 * Bestehende Adresse inline bearbeiten: erster Klick auf den Stift macht die Zellen editierbar,
 * der zweite Klick (Speichern) schickt die Werte an den Server.
 */
const editAddress = async (detail, options) => {
    const row = detail.row as HTMLTableRowElement;
    const keys = tableConfig["address"].columns
        .map(column => column.key)
        .filter(key => !options.hide.includes(key));
    const cells = Array.from(row.children).slice(0, keys.length) as HTMLTableCellElement[];

    if (row.dataset.editing !== "true") {
        row.dataset.editing = "true";
        cells.forEach(cell => {
            cell.contentEditable = "true";
            cell.classList.add("outline", "outline-1", "outline-line");
        });
        cells[0]?.focus();
        return;
    }

    const data = {};
    keys.forEach((key, index) => data[key] = cells[index].textContent.trim());

    const response = await ajax.put(`/api/v1/customer/${customerData.id}/address/${detail.id}`, data);
    if (!response.success || response.data?.status !== "success") {
        notifyFailure(response, "Die Adresse konnte nicht gespeichert werden.");
        /* der Klick hat den Button schon auf „Bearbeiten“ zurückgesetzt, bearbeitet wird aber weiter */
        setRowEditState(row, true);
        return;
    }

    row.dataset.editing = "false";
    cells.forEach(cell => {
        cell.contentEditable = "false";
        cell.classList.remove("outline", "outline-1", "outline-line");
    });
    notification("", "success");
}

const addAddress = async (table, options) => {
    const lastRow = table.querySelector("tbody").lastChild.children;
    const data = {};
    Array.from(lastRow).forEach(el => {
        const key = el.dataset.key;
        if (key == undefined) {
            return;
        }
        const value = el.innerHTML;
        data[key] = value;
    });
    data["id_customer"] = customerData.id;

    if (data["art"] == "") {
        data["art"] = 3;
    }

    const response = await ajax.post(`/api/v1/tables/address`, {
        "conditions": JSON.stringify(data),
    });
    for (var i in response.data) {
        data[i] = response.data[i];
    }
    addRow(data, table, options);
}

const colorTable = async () => {
    const data = await ajax.get(`/api/v1/customer/${customerData.id}/colors`);
    const config = tableConfig["color"];
    config.columns.unshift({
        "key": "id_order",
        "label": "Auftrag",
    });
    const options = {
        "hide": ["id"],
        "hideOptions": ["all"],
    };
    renderTable("colorTable", config.columns, data.data, options);
}

fnNames.click_toggleArchiveOptions = (e) => {
    const target = e.target as HTMLButtonElement;
    const nextEl = target.nextElementSibling;
    nextEl.classList.toggle("hidden");
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
