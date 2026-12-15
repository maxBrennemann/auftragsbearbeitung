import { ajax } from "js-classes/ajax";
import { addBindings, getVariable } from "js-classes/bindings"
import { notification } from "js-classes/notifications";

import { initColors } from "../auftrag/colorManager";
import { initNotes } from "../auftrag/noteStepManager";
import { initOrderManager } from "../auftrag/orderManager";
import { initTimeTransfer, reloadTimeTransfer } from "../auftrag/timeTransfer";
import { initVehicles } from "../auftrag/vehicleManager";
import { notifyFailure } from "../classes/feedback";
import { closePopupFor, createPopup, loader } from "../classes/helpers";
import { initImagePreviewListener } from "../classes/imagePreview";
import { getItemsTable, initInvoiceItems, refreshItems } from "../classes/invoiceItems";
import { initFileUploader } from "../classes/upload";
import { FunctionMap } from "../types/types";

import "../auftrag/calculateGas";

/* global variables */
const orderConfig = {
    aufschlag: 0,
    auftragsId: 0,
    times: [],
    table: null as HTMLTableElement | null,
}

const fnNames = {} as FunctionMap;

export const getOrderId = () => {
    return orderConfig.auftragsId;
}

export const getCustomerId = () => {
    const customerId = getVariable("customerId");
    if (customerId === undefined) {
        return -1;
    }
    return parseInt(customerId);
}

const initCode = async () => {
    const url = new URL(window.location.href);
    const idParam = url.searchParams.get("id") ?? "";
    const orderId = parseInt(idParam);

    if (isNaN(orderId) || orderId <= 0) {
        return;
    }

    orderConfig.auftragsId = orderId;

    addBindings(fnNames);

    if (document.getElementById("orderFinished")) {
        initInvoice();
        return;
    }

    initFileUploader({
        "order": {
            "location": `/api/v1/order/${orderConfig.auftragsId}/add-files`,
        },
    });
    /* neu hochgeladene Dateien sofort in der Liste zeigen (die Antwort enthält die gerenderte Liste) */
    document.querySelector('input[data-type="order"]')?.addEventListener("fileUploaded", (e: Event) => {
        const html = (e as CustomEvent).detail?.filesHtml;
        if (typeof html === "string") {
            renderOrderFiles(html);
        }
    });
    initOrderManager(orderConfig.auftragsId);
    initNotes(orderConfig.auftragsId);
    initVehicles(getCustomerId(), orderConfig.auftragsId);
    initColors(orderConfig.auftragsId);

    orderConfig.table = await getItemsTable("auftragsPostenTable", orderConfig.auftragsId, "order");
    orderConfig.table.addEventListener("rowInsert", reloadPostenListe);
    initInvoiceItems(orderConfig.auftragsId);
    initTimeTransfer(orderConfig.auftragsId, refreshItems);

    /* Posten hinzugefügt, gelöscht, verschoben: Rechnungsposten neu laden; ein gelöschter Zeitposten gibt seine erfassten Zeiten wieder frei */
    document.addEventListener("itemsChanged", () => {
        reloadPostenListe();
        reloadTimeTransfer();
    });
}

fnNames.click_deleteOrderFile = (e: any) => {
    const fileId = e.currentTarget.dataset.fileId;

    if (!confirm("Möchten Sie diese Datei wirklich löschen?")) {
        return;
    }

    ajax.delete(`/api/v1/order/${orderConfig.auftragsId}/files/${fileId}`).then((r: any) => {
        if (!r.success) {
            notification(r.error ?? "Die Datei konnte nicht gelöscht werden", "failure");
            return;
        }
        renderOrderFiles(r.data.files);
    });
}

/* js-classes bindet pro Element: die Löschen-Buttons der neu gezeichneten Liste brauchen eine neue Bindung */
const renderOrderFiles = (html: string): void => {
    (document.getElementById("showFilePrev") as HTMLElement).innerHTML = html;
    initImagePreviewListener();
    addBindings(fnNames);
}

/* changes the contact person connected with the order */
const changeContact = (e: any) => {
    const value = e.currentTarget.value;

    ajax.post(`/api/v1/order/${orderConfig.auftragsId}/contact-person`, {
        "idContact": value,
    }).then(r => {
        if (r.data?.status == "success") {
            notification("", "success");
        } else {
            notifyFailure(r, "Der Ansprechpartner konnte nicht geändert werden.");
        }
    });
}

fnNames.click_toggleOrderDescription = () => {
    const toggleUp = document.querySelector(".toggle-up") as HTMLElement;
    const toggleDown = document.querySelector(".toggle-down") as HTMLElement;

    const el = document.querySelector(".orderDescription.hidden") as HTMLElement;
    const rep = document.querySelector(".orderDescription:not(.hidden)") as HTMLElement;

    el.classList.toggle("hidden");
    rep.classList.toggle("hidden");

    toggleUp.classList.toggle("hidden");
    toggleDown.classList.toggle("hidden");
}

fnNames.click_showAuftrag = () => {
    const url = new URL(window.location.href);
    url.searchParams.set("show", "true");
    window.location.href = url.toString();
}

fnNames.click_showAuftragsverlauf = function () { }

fnNames.click_toggleInvoiceItems = e => {
    const value = e.currentTarget.checked;
    ajax.put(`/api/v1/settings/filter-order-posten`, {
        "status": value,
    }).then(async () => {
        orderConfig.table?.parentNode?.removeChild(orderConfig.table);
        orderConfig.table = await getItemsTable("auftragsPostenTable", orderConfig.auftragsId, "order");
        orderConfig.table.addEventListener("rowInsert", reloadPostenListe);
    });
}

const reloadPostenListe = async () => {
    const response = await ajax.get(`/api/v1/order-items/${orderConfig.auftragsId}/invoice`);
    (document.getElementById("invoicePostenTable") as HTMLElement).innerHTML = response.data["invoicePostenTable"];
}

fnNames.write_changeContact = changeContact;

fnNames.click_setPayed = () => {
    const date = (document.getElementById("inputPayDate") as HTMLInputElement).value;
    const paymentType = (document.getElementById("paymentType") as HTMLInputElement).value;
    const invoiceId = getVariable("invoiceId");

    if (!date) {
        notification("Bitte ein Zahlungsdatum angeben.", "failure");
        return;
    }

    return ajax.post(`/api/v1/invoice/${invoiceId}/paid`, {
        "date": date,
        "paymentType": paymentType,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Die Zahlung konnte nicht gespeichert werden.");
            return;
        }

        /* der Zahlungsstand wird serverseitig gerendert (orderFinishedView.php) */
        reloadWithNotice("Zahlung gespeichert.", "success");
    });
}

/* Hinweise überleben das Neuladen über die Persistenz von js-classes (global.ts: setNotificationPersistance) */
const reloadWithNotice = (message: string, type: "success" | "warning"): void => {
    notification(message, type, "", type === "warning" ? 15000 : 5000);
    window.location.reload();
}

fnNames.click_createCreditNote = () => {
    const amountInput = document.getElementById("creditNoteAmount") as HTMLInputElement;
    const reasonInput = document.getElementById("creditNoteReason") as HTMLInputElement;
    const sendMail = (document.getElementById("creditNoteSendMail") as HTMLInputElement).checked;

    const amount = parseFloat(amountInput.value.replace(",", "."));
    const reason = reasonInput.value.trim();

    if (isNaN(amount) || amount <= 0) {
        notification("Bitte einen Betrag größer 0 angeben.", "failure");
        return;
    }

    if (reason === "") {
        notification("Bitte einen Grund für die Gutschrift angeben.", "failure");
        return;
    }

    const formatted = amount.toLocaleString("de-DE", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (!confirm(`Gutschrift über ${formatted} € netto erstellen? Sie erhält eine eigene Nummer und kann danach nicht mehr geändert werden.`)) {
        return;
    }

    const invoiceId = getVariable("invoiceId");
    return ajax.post(`/api/v1/invoice/${invoiceId}/credit-notes`, {
        "orderId": getOrderId(),
        "amount": amount,
        "reason": reason,
        "sendMail": sendMail ? 1 : 0,
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Gutschrift konnte nicht erstellt werden.");
            return;
        }

        if (r.data.mailRequested && !r.data.mailSent) {
            reloadWithNotice(`Gutschrift Nr. ${r.data.number} wurde erstellt, konnte aber nicht per E-Mail versendet werden.`, "warning");
            return;
        }

        reloadWithNotice(`Gutschrift Nr. ${r.data.number} wurde erstellt.`, "success");
    });
}

fnNames.click_sendCreditNote = (e: any) => {
    const creditNoteId = e.currentTarget.dataset.id;

    if (!confirm("Gutschrift per E-Mail an den Kunden senden?")) {
        return;
    }

    const invoiceId = getVariable("invoiceId");
    return ajax.post(`/api/v1/invoice/${invoiceId}/credit-notes/${creditNoteId}/send`, {
        "orderId": getOrderId(),
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Gutschrift konnte nicht versendet werden.");
            return;
        }
        notification("", "success");
    });
}

fnNames.click_setUnpaid = () => {
    if (!confirm("Soll die Rechnung wirklich als unbezahlt markiert werden?")) {
        return;
    }

    const invoiceId = getVariable("invoiceId");

    return ajax.delete(`/api/v1/invoice/${invoiceId}/paid`).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Der Zahlungsstand konnte nicht geändert werden.");
            return;
        }

        reloadWithNotice("Rechnung ist wieder als unbezahlt markiert.", "success");
    });
}

const initInvoice = () => {
    const invoiceEmbed = document.getElementById("invoiceEmbed") as HTMLEmbedElement;
    fetch(invoiceEmbed.src).then(response => {
        if (response.status == 404) {
            const el = document.getElementById("showMissingFileWarning") as HTMLDivElement;
            el.classList.remove("hidden");
            el.classList.add("flex");
        }
    });
}

fnNames.click_recreateInvoice = () => {
    const invoiceId = getVariable("invoiceId");
    return ajax.post(`/api/v1/invoice/${invoiceId}/complete`, {
        "orderId": getOrderId(),
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Die Rechnung konnte nicht neu erstellt werden.");
            return;
        }

        /* neu erzeugte Datei anzeigen und den Hinweis auf die fehlende Datei ausblenden */
        const invoiceEmbed = document.getElementById("invoiceEmbed") as HTMLEmbedElement;
        const src = invoiceEmbed.src;
        invoiceEmbed.src = "";
        invoiceEmbed.src = src;
        const el = document.getElementById("showMissingFileWarning") as HTMLDivElement;
        el.classList.add("hidden");
        el.classList.remove("flex");
        notification("", "success");
    });
}

fnNames.click_cancelInvoice = () => {
    const reason = (document.getElementById("cancelInvoiceReason") as HTMLInputElement).value.trim();
    const sendMail = (document.getElementById("cancelInvoiceSendMail") as HTMLInputElement).checked;

    if (reason === "") {
        notification("Bitte einen Grund für die Stornierung angeben.", "failure");
        return;
    }

    if (!confirm("Rechnung wirklich stornieren? Es wird eine Stornorechnung mit eigener Nummer erstellt. Das kann nicht rückgängig gemacht werden.")) {
        return;
    }

    const invoiceId = getVariable("invoiceId");
    return ajax.post(`/api/v1/invoice/${invoiceId}/cancel`, {
        "orderId": getOrderId(),
        "reason": reason,
        "sendMail": sendMail ? 1 : 0,
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Rechnung konnte nicht storniert werden.");
            return;
        }

        if (r.data.mailRequested && !r.data.mailSent) {
            reloadWithNotice(`Stornorechnung Nr. ${r.data.number} wurde erstellt, konnte aber nicht per E-Mail versendet werden.`, "warning");
            return;
        }

        reloadWithNotice(`Stornorechnung Nr. ${r.data.number} wurde erstellt.`, "success");
    });
}

fnNames.click_showInvoice = () => {
    const el = document.querySelector("#showInvoice") as HTMLElement;
    const link = el.dataset.link ?? location.href;
    location.href = link;
}

fnNames.click_showInvoicePreview = () => {
    const el = document.querySelector("#showInvoicePreview") as HTMLElement;
    const link = el.dataset.link ?? location.href;
    location.href = link;
}

/* Auftragsbestätigung: standardmäßig mit Preisen, wahlweise nur mit Leistungsliste */
fnNames.click_showOrderConfirmation = () => {
    const orderId = getOrderId();
    const div = document.createElement("div");

    const title = document.createElement("h3");
    title.className = "font-semibold";
    title.textContent = "Auftragsbestätigung";

    const hint = document.createElement("p");
    hint.className = "field-hint";
    hint.textContent = "Bestätigt dem Kunden Umfang, Termin und Preis des Auftrags. Bezug ist die Auftragsnummer.";

    const label = document.createElement("label");
    label.className = "inline-flex items-center gap-1.5 mt-3 text-sm";
    const pricesCheckbox = document.createElement("input");
    pricesCheckbox.type = "checkbox";
    pricesCheckbox.checked = true;
    label.append(pricesCheckbox, "Preise anzeigen");

    div.append(title, hint, label);
    const btnContainer = createPopup(div);
    const prices = () => pricesCheckbox.checked ? "1" : "0";

    const previewBtn = document.createElement("button");
    previewBtn.className = "btn-secondary ml-2";
    previewBtn.textContent = "Vorschau";
    previewBtn.addEventListener("click", () => {
        window.open(`/api/v1/order/${orderId}/confirmation/pdf?prices=${prices()}`, "_blank");
    });

    const sendBtn = document.createElement("button");
    sendBtn.className = "btn-primary ml-2";
    sendBtn.textContent = "Per E-Mail senden";
    sendBtn.addEventListener("click", () => {
        if (!confirm("Auftragsbestätigung per E-Mail an den Kunden senden?")) {
            return;
        }

        sendBtn.disabled = true;
        ajax.post(`/api/v1/order/${orderId}/confirmation/send`, {
            "prices": prices(),
        }).then((r: any) => {
            sendBtn.disabled = false;
            if (!r.success || r.data?.status !== "success") {
                notifyFailure(r, "Die Auftragsbestätigung konnte nicht versendet werden.");
                return;
            }
            notification("", "success");
            closePopupFor(btnContainer);
        });
    });

    btnContainer.append(previewBtn, sendBtn);
}

loader(initCode);
