import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification } from "js-classes/notifications";
import { Check, Trash2 } from "lucide";

import { DragSortManager } from "../classes/DragSortManager";
import { notifyFailure } from "../classes/feedback";
import { createPopup, closePopupFor } from "../classes/helpers";
import { iconHtml } from "../classes/icon";
import { getItemsTable, initInvoiceItems } from "../classes/invoiceItems";
import { FunctionMap } from "../types/types";

const functionNames: FunctionMap = {};

const removedAltNames: number[] = [];
let currentOfferId = 0;
let currentCustomerId = 0;

const init = () => {
    addBindings(functionNames);

    /* Posten angelegt, geändert, gelöscht oder umsortiert */
    document.addEventListener("itemsChanged", () => {
        getPDF();
        getSummary();
    });

    /* /angebot?id=<Angebot> öffnet ein Angebot direkt, z. B. über den Link im Auftrag */
    const offerId = Number(new URL(window.location.href).searchParams.get("id"));
    if (offerId > 0) {
        loadOffer(offerId);
    }
}

const showOffer = (content: string, offerId: number, customerId: number) => {
    currentOfferId = offerId;
    currentCustomerId = customerId;

    (document.getElementById("insTemp") as HTMLElement).innerHTML = content;
    (document.getElementById("listOpenOffers") as HTMLElement).classList.add("hidden");
    (document.getElementById("newOffer") as HTMLElement).classList.add("hidden");

    getItemsTable("auftragsPostenTable", offerId, "offer");
    initInvoiceItems(offerId, "offer");
    getPDF();

    // Ausgewählte Texte bringt offerView.php bereits als aria-pressed="true" mit.
    // Textkarten sind role="button": auch per Tastatur (Enter/Leertaste) umschaltbar
    document.querySelector(".defaultOfferTexts")?.addEventListener("keydown", (e: Event) => {
        const event = e as KeyboardEvent;
        const card = (event.target as HTMLElement).closest<HTMLElement>(".offerTexts");
        if (card && event.target === card && (event.key === "Enter" || event.key === " ")) {
            event.preventDefault();
            card.click();
        }
    });

    /* insTemp's content (incl. the new address/contact/alt-name controls) is inserted after
     * init() already ran addBindings() once, so newly inserted [data-binding]/[data-write]
     * elements need to be bound again here */
    addBindings(functionNames);
}

functionNames.click_newOffer = () => {
    const customerId = (document.getElementById("kdnr") as HTMLInputElement).value;
    ajax.get(`/api/v1/order-items/offer/template/${customerId}`).then((r: any) => {
        const url = new URL(window.location.href);
        url.searchParams.set("kdnr", customerId);
        url.searchParams.set("id", String(r.data.offerId));
        window.history.pushState({}, '', url);

        showOffer(r.data.content, r.data.offerId, r.data.customerId);
    });
}

const loadOffer = (offerId: number) => {
    ajax.get(`/api/v1/order-items/offer/${offerId}/edit`).then((r: any) => {
        if (!r.data?.content) {
            notifyFailure(r, "Das Angebot konnte nicht geladen werden.");
            return;
        }
        showOffer(r.data.content, r.data.offerId, r.data.customerId);
    });
}

functionNames.click_loadOffer = (e: CustomEvent) => {
    const target = (e.currentTarget as HTMLElement)!;
    const offerId = Number(target.dataset.id);

    const url = new URL(window.location.href);
    url.searchParams.set("id", String(offerId));
    window.history.pushState({}, '', url);

    loadOffer(offerId);
}

/* Angebotsdatum, Gültig bis, Leistungsdatum, Referenz des Kunden */
functionNames.write_setOfferData = (e: Event) => {
    const target = e.currentTarget as HTMLInputElement;
    ajax.put(`/api/v1/order/offer/${currentOfferId}/data`, {
        "field": target.dataset.field,
        "value": target.value,
    }).then((r: any) => {
        if (r.data?.message !== "OK") {
            notifyFailure(r, "Die Angabe konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");
        getPDF();
    });
}

functionNames.click_storeOffer = () => {
    ajax.put(`/api/v1/order/offer/${currentOfferId}/complete`, {}).then((r: any) => {
        if (!r.success) {
            notifyFailure(r, "Das Angebot konnte nicht abgeschlossen werden.");
            return;
        }
        window.location.href = "/angebot";
    });
}

functionNames.click_sendOffer = () => {
    if (!confirm("Angebot per E-Mail an den Kunden senden?")) {
        return;
    }

    ajax.post(`/api/v1/order/offer/${currentOfferId}/send`, {}).then((r: any) => {
        if (!r.success || !r.data?.success) {
            notifyFailure(r, "Das Angebot konnte nicht versendet werden.");
            return;
        }
        notification("", "success");
    });
}

const openNewOrder = (groupId: number = 0) => {
    const url = new URL(window.location.origin + "/neuer-auftrag");
    url.searchParams.set("id", String(currentCustomerId));
    url.searchParams.set("fromOffer", String(currentOfferId));
    if (groupId > 0) {
        url.searchParams.set("offerGroup", String(groupId));
    }
    window.location.href = url.href;
}

/* an offer with variants is accepted for one variant: only its items and the shared items go into the order */
functionNames.click_acceptOffer = () => {
    const groups = getGroups();
    if (groups.length === 0) {
        if (confirm("Angebot annehmen und daraus einen Auftrag anlegen?")) {
            openNewOrder();
        }
        return;
    }

    const div = document.createElement("div");
    const title = document.createElement("h3");
    title.className = "font-semibold";
    title.textContent = "Welche Variante wurde angenommen?";
    const hint = document.createElement("p");
    hint.className = "field-hint";
    hint.textContent = "In den Auftrag werden die Posten dieser Variante und die gemeinsamen Posten übernommen.";
    const select = document.createElement("select");
    select.className = "input-primary w-full mt-2";
    select.setAttribute("aria-label", "Angenommene Variante");
    groups.forEach(group => select.add(new Option(group.title, String(group.id))));
    div.append(title, hint, select);

    const btnContainer = createPopup(div);
    const acceptBtn = document.createElement("button");
    acceptBtn.className = "btn-primary";
    acceptBtn.textContent = "Annehmen und Auftrag anlegen";
    acceptBtn.addEventListener("click", () => {
        closePopupFor(btnContainer);
        openNewOrder(Number(select.value));
    });
    btnContainer.appendChild(acceptBtn);
}

const getGroups = (): { id: number, title: string }[] => {
    const inputs = document.querySelectorAll<HTMLInputElement>(".offerGroupList input[data-id]");
    return Array.from(inputs).map(input => ({
        id: Number(input.dataset.id),
        title: input.value,
    }));
}

functionNames.click_addGroup = () => {
    const input = document.getElementById("newOfferGroup") as HTMLInputElement;
    const title = input.value.trim();
    if (title === "") {
        notification("Bitte einen Namen für die Variante angeben.", "failure");
        return;
    }

    ajax.post(`/api/v1/order/offer/${currentOfferId}/groups`, {
        "title": title,
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Variante konnte nicht angelegt werden.");
            return;
        }

        const row = document.createElement("div");
        row.className = "flex gap-2";
        row.dataset.id = r.data.id;

        const nameInput = document.createElement("input");
        nameInput.className = "input-primary flex-1";
        nameInput.value = r.data.title;
        nameInput.setAttribute("aria-label", "Name der Variante");
        nameInput.dataset.id = r.data.id;
        nameInput.dataset.write = "true";
        nameInput.dataset.fun = "renameGroup";

        const deleteBtn = document.createElement("button");
        deleteBtn.type = "button";
        deleteBtn.className = "btn-ghost btn-icon text-danger";
        deleteBtn.title = "Variante löschen";
        deleteBtn.setAttribute("aria-label", "Variante löschen");
        deleteBtn.dataset.id = r.data.id;
        deleteBtn.dataset.binding = "true";
        deleteBtn.dataset.fun = "deleteGroup";
        deleteBtn.innerHTML = iconHtml(Trash2);

        row.append(nameInput, deleteBtn);
        document.querySelector(".offerGroupList")?.appendChild(row);
        input.value = "";
        addBindings(functionNames);
        notification("", "success");
        getPDF();
        getSummary();
    });
}

functionNames.write_renameGroup = (e: Event) => {
    const input = e.currentTarget as HTMLInputElement;
    ajax.put(`/api/v1/order/offer/${currentOfferId}/groups/${input.dataset.id}`, {
        "title": input.value,
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Variante konnte nicht umbenannt werden.");
            return;
        }
        notification("", "success");
        getPDF();
        getSummary();
    });
}

functionNames.click_deleteGroup = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    if (!confirm("Variante löschen? Ihre Posten bleiben erhalten und gelten danach für alle Varianten.")) {
        return;
    }

    ajax.delete(`/api/v1/order/offer/${currentOfferId}/groups/${target.dataset.id}`).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            notifyFailure(r, "Die Variante konnte nicht gelöscht werden.");
            return;
        }
        target.closest(".offerGroupList > div")?.remove();
        notification("", "success");
        getPDF();
        getSummary();
    });
}

functionNames.click_rejectOffer = () => {
    if (!confirm("Möchtest Du das Angebot wirklich ablehnen?")) {
        return;
    }

    ajax.put(`/api/v1/order/offer/${currentOfferId}/reject`, {}).then((r: any) => {
        if (!r.success) {
            notifyFailure(r, "Das Angebot konnte nicht als abgelehnt markiert werden.");
            return;
        }
        window.location.href = "/angebot";
    });
}

functionNames.write_selectAddress = (e: Event) => {
    const target = e.currentTarget as HTMLInputElement;
    ajax.post(`/api/v1/order/offer/${currentOfferId}/address`, {
        "customerId": currentCustomerId,
        "addressId": target.value,
    }).then((r: any) => {
        if (r.data?.message !== "OK") {
            notifyFailure(r, "Die Adresse konnte nicht übernommen werden.");
            return;
        }
        notification("", "success");
        getPDF();
    });
}

functionNames.write_selectContact = (e: Event) => {
    const target = e.currentTarget as HTMLInputElement;
    ajax.post(`/api/v1/order/offer/${currentOfferId}/contact`, {
        "customerId": currentCustomerId,
        "contactId": target.value,
    }).then((r: any) => {
        if (r.data?.message !== "OK") {
            notifyFailure(r, "Der Ansprechpartner konnte nicht übernommen werden.");
            return;
        }
        notification("", "success");
        getPDF();
    });
}

functionNames.click_addText = () => {
    const input = document.getElementById("newOfferText") as HTMLInputElement;

    ajax.post(`/api/v1/order/offer/${currentOfferId}/text`, {
        "text": input.value,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Der Text konnte nicht hinzugefügt werden.");
            return;
        }
        notification("", "success");

        const newText = document.createElement("div");
        newText.className = "offerTexts choice-card";
        newText.setAttribute("role", "button");
        newText.tabIndex = 0;
        newText.setAttribute("aria-pressed", "true");
        newText.dataset.active = "1";
        newText.dataset.id = r.data.id;
        const mark = document.createElement("span");
        mark.className = "choice-mark";
        mark.setAttribute("aria-hidden", "true");
        mark.innerHTML = iconHtml(Check, { size: 12 });
        const newTextContent = document.createElement("p");
        newTextContent.className = "max-h-20 overflow-auto flex-auto text-sm";
        newTextContent.textContent = input.value;
        newText.append(mark, newTextContent);
        newText.addEventListener("click", toggleText);

        document.querySelector(".defaultOfferTexts")?.appendChild(newText);
        input.value = "";

        getPDF();
    });
}

functionNames.click_editText = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    e.stopPropagation();

    const id = target.dataset.id;
    const card = target.closest(".offerTexts") as HTMLElement;
    const textEl = card.querySelector("p") as HTMLElement;

    const div = document.createElement("div");
    div.classList.add("w-96");

    const title = document.createElement("p");
    title.classList.add("font-semibold");
    title.innerHTML = "Text bearbeiten";

    const textarea = document.createElement("textarea");
    textarea.className = "input-primary w-full mt-2";
    textarea.rows = 4;
    textarea.value = textEl.innerText;

    div.appendChild(title);
    div.appendChild(textarea);

    const btnContainer = createPopup(div);

    const saveBtn = document.createElement("button");
    saveBtn.classList.add("btn-primary");
    saveBtn.innerHTML = "Übernehmen";

    saveBtn.addEventListener("click", () => {
        const newText = textarea.value;
        ajax.put(`/api/v1/order/offer/${currentOfferId}/text/${id}`, {
            "text": newText,
        }).then((r: any) => {
            if (r.data?.status !== "success") {
                notifyFailure(r, "Der Text konnte nicht gespeichert werden.");
                return;
            }
            notification("", "success");
            textEl.innerText = newText;
            getPDF();
        });
        closePopupFor(btnContainer);
    });
    btnContainer.appendChild(saveBtn);
}

functionNames.click_deleteText = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    e.stopPropagation();

    if (!confirm("Soll dieser Text wirklich gelöscht werden?")) {
        return;
    }

    const id = target.dataset.id;
    ajax.delete(`/api/v1/order/offer/${currentOfferId}/text/${id}`).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Der Text konnte nicht gelöscht werden.");
            return;
        }
        notification("", "success");
        target.closest(".offerTexts")?.remove();
        getPDF();
    });
}

const toggleText = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    const wasPressed = target.getAttribute("aria-pressed") === "true";
    // sofort sichtbar umschalten, bei Fehler zurücksetzen
    target.setAttribute("aria-pressed", String(!wasPressed));

    ajax.put(`/api/v1/order/offer/${currentOfferId}/text`, {
        "textId": target.dataset.id,
        "text": target.innerText,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            target.setAttribute("aria-pressed", String(wasPressed));
            notifyFailure(r, "Der Text konnte nicht umgeschaltet werden.");
            return;
        }
        notification("", "success");

        target.dataset.active = target.dataset.active == "1" ? "0" : "1";
        if (r.data.id) {
            target.dataset.id = r.data.id;
        }

        getPDF();
    });
}

functionNames.click_toggleText = toggleText;

functionNames.click_changeItemsOrder = async () => {
    const template = await ajax.get(`/api/v1/template/offer/items-order`, {
        "offerId": currentOfferId,
        "customerId": currentCustomerId,
    });
    const div = document.createElement("div");
    div.innerHTML = template.data.template;
    const btnContainer = createPopup(div);

    const saveBtn = document.createElement("button");
    saveBtn.classList.add("btn-primary");
    saveBtn.innerHTML = "Übernehmen";

    saveBtn.addEventListener("click", () => {
        saveOrder(div);
        closePopupFor(btnContainer);
    });
    btnContainer.appendChild(saveBtn);

    manageItemsOrder(div);
    addBindings(functionNames);
}

const manageItemsOrder = (div: HTMLDivElement) => {
    const group = div.querySelector(".offerItemsGroup") as HTMLElement;
    new DragSortManager(group, {
        itemSelector: ":scope > div",
        handleSelector: ".drag-handle",
        dataFields: ["type"],
    });

    /* an item assigned to a variant moves below that variant, so the dialog shows the order of the PDF */
    group.querySelectorAll<HTMLSelectElement>(".offerItemGroupSelect").forEach(select => {
        select.addEventListener("change", () => {
            const row = select.closest<HTMLElement>("[data-type]")!;
            const groupId = select.value;
            row.dataset.group = groupId;
            row.classList.toggle("ml-6", groupId !== "0");

            if (groupId === "0") {
                return;
            }

            const header = group.querySelector<HTMLElement>(`:scope > div[data-type="group"][data-id="${groupId}"]`);
            if (header === null) {
                return;
            }

            let anchor: HTMLElement = header;
            while (anchor.nextElementSibling instanceof HTMLElement
                && anchor.nextElementSibling.dataset.type === "item"
                && anchor.nextElementSibling.dataset.group === groupId) {
                anchor = anchor.nextElementSibling;
            }
            if (anchor !== row) {
                anchor.after(row);
            }
        });
    });
}

const saveOrder = (div: HTMLDivElement) => {
    const rows = div.querySelectorAll<HTMLElement>(".offerItemsGroup > div");
    const positions = Array.from(rows).map(row => ({
        id: Number(row.dataset.id),
        type: row.dataset.type,
        group: Number(row.querySelector<HTMLSelectElement>(".offerItemGroupSelect")?.value ?? row.dataset.group ?? 0),
    }));

    ajax.put(`/api/v1/order/offer/${currentOfferId}/positions`, {
        "positions": JSON.stringify(positions),
        "customerId": currentCustomerId,
    }).then((r: any) => {
        if (!r.success) {
            notifyFailure(r, "Die Reihenfolge konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");
        getItemsTable("auftragsPostenTable", currentOfferId, "offer");
        getPDF();
        getSummary();
    });
}

functionNames.click_addAltName = async () => {
    const template = await ajax.get(`/api/v1/template/offer/alt-names`, {
        "offerId": currentOfferId,
        "customerId": currentCustomerId,
    });
    const div = document.createElement("div");
    div.innerHTML = template.data.template;
    const btnContainer = createPopup(div);

    const saveBtn = document.createElement("button");
    saveBtn.classList.add("btn-primary");
    saveBtn.innerHTML = "Übernehmen";

    saveBtn.addEventListener("click", () => {
        saveAltNames(div);
        closePopupFor(btnContainer);
    });
    btnContainer.appendChild(saveBtn);

    addBindings(functionNames);
}

functionNames.click_addNewAltName = (e: Event) => {
    const template = document.getElementById("invoiceAltNameTemplate") as HTMLTemplateElement;
    const target = e.target as HTMLElement;
    const content = template.content.cloneNode(true);
    target.parentNode?.insertBefore(content, target);
    addBindings(functionNames);
}

functionNames.click_removeAltName = (e: Event) => {
    const target = e.target as HTMLElement;
    const input = target.previousElementSibling as HTMLInputElement;

    if (input.hasAttribute("data-id")) {
        const id = parseInt(input.dataset.id ?? "");
        removedAltNames.push(id);
    }

    const div = target.parentNode as HTMLDivElement;
    div.parentNode?.removeChild(div);
}

const saveAltNames = (container: HTMLElement) => {
    const inputs = container.querySelectorAll<HTMLInputElement>("div input");
    const add: string[] = [];
    const edit: { id: number, text: string }[] = [];
    inputs.forEach(input => {
        if (input.hasAttribute("data-id")) {
            const id = parseInt(input.dataset.id ?? "");
            edit.push({
                "id": id,
                "text": input.value,
            });
        } else {
            add.push(input.value);
        }
    })

    ajax.post(`/api/v1/order/offer/${currentOfferId}/alt-names`, {
        "customerId": currentCustomerId,
        "add": JSON.stringify(add),
        "edit": JSON.stringify(edit),
        "remove": JSON.stringify(removedAltNames),
    }).then(() => {
        removedAltNames.length = 0;
        getPDF();
    })
}

functionNames.click_deleteOffer = () => {
    if (!confirm("Möchtest Du das Angebot wirklich löschen?")) {
        return;
    }

    ajax.delete(`/api/v1/order/offer/${currentOfferId}`).then((r: any) => {
        if (!r.success) {
            notifyFailure(r, "Das Angebot konnte nicht gelöscht werden.");
            return;
        }
        window.location.href = "/angebot";
    });
}

/* lädt die Vorschau neu; der Zeitstempel verhindert, dass der Browser ein zwischengespeichertes PDF zeigt */
const getPDF = () => {
    const iframe = document.getElementById("offerPDFPreview") as HTMLIFrameElement | null;
    if (iframe === null) {
        return;
    }

    const url = new URL(iframe.src, window.location.origin);
    url.searchParams.set("t", String(Date.now()));
    iframe.src = url.href;
}

/* Summenübersicht unter den Posten */
const getSummary = async () => {
    const container = document.getElementById("offerSummary");
    if (container === null || currentOfferId === 0) {
        return;
    }

    const r: any = await ajax.get(`/api/v1/order/offer/${currentOfferId}/summary`);
    if (r.data?.template !== undefined) {
        container.innerHTML = r.data.template;
    }
}

if (document.readyState !== 'loading' ) {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
