import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification, notificationLoader, notificationReplace } from "js-classes/notifications";
import { Check } from "lucide";

import { DragSortManager } from "../classes/DragSortManager";
import { errorText, escapeHtml, notifyFailure } from "../classes/feedback";
import { createPopup, closePopupFor } from "../classes/helpers";
import { iconHtml } from "../classes/icon";
import { FunctionMap } from "../types/types";

const functionNames: FunctionMap = {};

const removedAltNames: number[] = [];
const config = {
    invoiceId: 0,
    orderId: 0,
}

function init() {
    addBindings(functionNames);

    const invoiceId = document.getElementById("invoiceId") as HTMLInputElement;
    if (invoiceId == null) {
        return;
    }

    config.invoiceId = parseInt(invoiceId.value);

    const orderId = document.getElementById("orderId") as HTMLInputElement;
    config.orderId = parseInt(orderId.value);
    // Ausgewählte Texte bringt rechnung.php bereits als aria-pressed="true" mit

    // Textkarten sind role="button": auch per Tastatur (Enter/Leertaste) umschaltbar
    document.querySelector(".defaultInvoiceTexts")?.addEventListener("keydown", (e: Event) => {
        const event = e as KeyboardEvent;
        const card = (event.target as HTMLElement).closest<HTMLElement>(".invoiceTexts");
        if (card && event.target === card && (event.key === "Enter" || event.key === " ")) {
            event.preventDefault();
            card.click();
        }
    });
}

functionNames.click_addText = () => {
    ajax.post(`/api/v1/invoice/${config.invoiceId}/text`, {
        "text": (document.getElementById("newText") as HTMLInputElement).value,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Der Text konnte nicht hinzugefügt werden.");
            return;
        }
        notification("", "success");

        const newText = document.createElement("div");
        newText.className = "invoiceTexts choice-card";
        newText.setAttribute("role", "button");
        newText.tabIndex = 0;
        newText.setAttribute("aria-pressed", "true");
        newText.dataset.active = "1";
        newText.dataset.id = r.data.id;

        const mark = document.createElement("span");
        mark.className = "choice-mark";
        mark.setAttribute("aria-hidden", "true");
        mark.innerHTML = iconHtml(Check, { size: 12 });

        const textEl = document.createElement("p");
        textEl.className = "flex-auto text-sm";
        textEl.textContent = (document.getElementById("newText") as HTMLInputElement).value;

        newText.append(mark, textEl);
        newText.onclick = toggleText;

        document.querySelector(".defaultInvoiceTexts")?.appendChild(newText);
        (document.getElementById("newText") as HTMLInputElement).value = "";

        getPDF();
    });
}

functionNames.click_editText = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    e.stopPropagation();

    const id = target.dataset.id;
    const card = target.closest(".invoiceTexts") as HTMLElement;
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
        ajax.put(`/api/v1/invoice/${config.invoiceId}/text/${id}`, {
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
    ajax.delete(`/api/v1/invoice/${config.invoiceId}/text/${id}`).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Der Text konnte nicht gelöscht werden.");
            return;
        }
        notification("", "success");
        target.closest(".invoiceTexts")?.remove();
        getPDF();
    });
}

const toggleText = (e: Event) => {
    const target = e.currentTarget as HTMLElement;
    const wasPressed = target.getAttribute("aria-pressed") === "true";
    // sofort sichtbar umschalten, bei Fehler zurücksetzen
    target.setAttribute("aria-pressed", String(!wasPressed));

    ajax.put(`/api/v1/invoice/${config.invoiceId}/text`, {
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

functionNames.write_invoiceDate = (e: Event) => {
    const element = e.target as HTMLInputElement;
    const date = element.value;
    ajax.post(`/api/v1/invoice/${config.invoiceId}/invoice-date`, {
        "date": date,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Das Rechnungsdatum konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");

        getPDF();
    });
}

functionNames.write_serviceDate = (e: Event) => {
    const element = e.target as HTMLInputElement;
    writePerformanceDate(element.value, "date");
}

functionNames.write_serviceDateWeek = (e: Event) => {
    const element = e.target as HTMLInputElement;
    writePerformanceDate(element.value, "week");
}

type PerformanceDateType = "date" | "week" | "invoice_date";

/* bei "invoice_date" (Hinweis „entspricht dem Rechnungsdatum“) wird kein Datum mitgeschickt */
const writePerformanceDate = (value: string, type: PerformanceDateType) => {
    if (!value && type !== "invoice_date") {
        return;
    }

    ajax.post(`/api/v1/invoice/${config.invoiceId}/service-date`, {
        "date": value,
        "type": type,
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Das Leistungsdatum konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");

        getPDF();
    });
}

functionNames.write_togglePerformanceDateVisibility = (e: Event) => {
    const element = e.target as HTMLInputElement;
    ajax.post(`/api/v1/invoice/${config.invoiceId}/service-date/visibility`, {
        "show": element.checked ? "1" : "0",
    }).then((r: any) => {
        if (r.data?.status !== "success") {
            notifyFailure(r, "Die Einstellung konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");

        getPDF();
    });
}

functionNames.write_selectPerformanceDateType = (e: Event) => {
    const element = e.target as HTMLSelectElement;
    const type = element.value as PerformanceDateType;

    const dateInput = document.getElementById("performanceDateInput") as HTMLInputElement;
    const weekInput = document.getElementById("performanceWeekInput") as HTMLInputElement;
    const invoiceDateHint = document.getElementById("performanceDateInvoiceDateHint");

    dateInput.classList.toggle("hidden", type !== "date");
    weekInput.classList.toggle("hidden", type !== "week");
    invoiceDateHint?.classList.toggle("hidden", type !== "invoice_date");

    const values: Record<PerformanceDateType, string> = {
        date: dateInput.value,
        week: weekInput.value,
        invoice_date: "",
    };
    writePerformanceDate(values[type], type);
}

/*
 * Abschließen erzeugt die PDF und verschickt die Rechnung, das dauert einige Sekunden: Button sperren und
 * Ladehinweis zeigen, danach zum Auftrag (zeigt den abgeschlossenen Zustand mit Rechnung und Zahlung).
 * Früher ging es per history.go(-1) zurück; war die Seite direkt geöffnet (neuer Tab, Link aus einer
 * Benachrichtigung), passierte dadurch gar nichts. Der Erfolgshinweis übersteht die Weiterleitung
 * (Persistenz in js-classes, global.ts).
 */
functionNames.click_completeInvoice = (e: Event) => {
    const button = e.currentTarget as HTMLButtonElement;
    if (button.disabled) {
        return;
    }

    const isReassign = button.dataset.reassign === "true";
    button.disabled = true;
    notificationLoader("completeInvoice", isReassign ? "Rechnung wird dem Auftrag zugeordnet …" : "Rechnung wird abgeschlossen …");

    ajax.post(`/api/v1/invoice/${config.invoiceId}/complete`, {
        "orderId": config.orderId,
    }).then((r: any) => {
        if (!r.success || r.data?.status !== "success") {
            const reason = errorText(r, "Die Rechnung konnte nicht abgeschlossen werden.");
            notificationReplace("completeInvoice", escapeHtml(reason), "failure", reason);
            button.disabled = false;
            return;
        }

        notificationReplace("completeInvoice", isReassign
            ? `Rechnung Nr. ${r.data.number} ist dem Auftrag wieder zugeordnet.`
            : `Rechnung Nr. ${r.data.number} wurde abgeschlossen.`, "success");
        window.location.href = `/auftrag?id=${config.orderId}`;
    });
}

functionNames.write_selectAddress = (e: Event) => {
    const target = e.currentTarget as HTMLInputElement;
    const addressId = target.value;

    ajax.post(`/api/v1/invoice/${config.invoiceId}/address`, {
        "addressId": addressId,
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
    const contactId = target.value;

    ajax.post(`/api/v1/invoice/${config.invoiceId}/contact`, {
        "contactId": contactId,
    }).then((r: any) => {
        if (r.data?.message !== "OK") {
            notifyFailure(r, "Der Ansprechpartner konnte nicht übernommen werden.");
            return;
        }
        notification("", "success");

        getPDF();
    });
}

functionNames.click_addAltName = async () => {
    const template = await ajax.get(`/api/v1/template/invoice/alt-names`, {
        "invoiceId": config.invoiceId,
        "orderId": config.orderId,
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

functionNames.click_changeItemsOrder = async () => {
    const template = await ajax.get(`/api/v1/template/invoice/items-order`, {
        "invoiceId": config.invoiceId,
        "orderId": config.orderId,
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

/*
 * Nur die direkten Zeilen sind sortierbar: mit itemSelector "div" wurden früher auch die inneren
 * Divs jeder Zeile erfasst, dadurch gingen Leereinträge an den Server, der die Reihenfolge mit
 * „Malformed data“ ablehnte.
 */
const manageItemsOrder = (div: HTMLDivElement) => {
    const group = div.querySelector(".invoiceItemsGroup") as HTMLElement;
    new DragSortManager(group, {
        itemSelector: ":scope > div",
        dataFields: ["type"],
        onOrderChange: () => {
            group.querySelectorAll<HTMLInputElement>(":scope > div input").forEach((el, index) => {
                el.value = (index + 1).toString();
            });
        },
    });
}

/* die Reihenfolge wird beim Speichern aus dem Dialog gelesen, auch wenn nichts verschoben wurde */
const saveOrder = (div: HTMLDivElement) => {
    const rows = div.querySelectorAll<HTMLElement>(".invoiceItemsGroup > div");
    const positions = Array.from(rows).map((row, index) => ({
        id: Number(row.dataset.id),
        type: row.dataset.type,
        position: index + 1,
    }));

    ajax.put(`/api/v1/invoice/${config.invoiceId}/positions`, {
        "positions": JSON.stringify(positions),
        "orderId": config.orderId,
    }).then((r: any) => {
        if (!r.success) {
            notifyFailure(r, "Die Reihenfolge konnte nicht gespeichert werden.");
            return;
        }
        notification("", "success");
        getPDF();
    });
}

const saveAltNames = (container: HTMLElement) => {
    const inputs = container.querySelectorAll<HTMLInputElement>("div input");
    const add: string[] = [];
    const edit: {id: number, text: string}[] = [];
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

    ajax.post(`/api/v1/invoice/${config.invoiceId}/alt-names`, {
        "add": JSON.stringify(add),
        "edit": JSON.stringify(edit),
        "remove": JSON.stringify(removedAltNames),
    }).then(() => {
        removedAltNames.length = 0;
        getPDF();
    })
}

const getPDF = () => {
    const iframe = document.getElementById("invoicePDFPreview") as HTMLIFrameElement;
    const src = iframe.src;
    iframe.src = "";
    iframe.src = src;
}

functionNames.click_goBack = () => {
    window.history.go(-1);
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
