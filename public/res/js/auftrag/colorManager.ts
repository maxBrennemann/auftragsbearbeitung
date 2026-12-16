import { Colorpicker } from "colorpicker/colorpicker";
import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings";
import { notification } from "js-classes/notifications";

import { notifyFailure } from "../classes/feedback";
import { closePopupFor, createPopup } from "../classes/helpers";
import { FunctionMap } from "../types/types";

/* Server rendert die Farbliste des Auftrags nach jeder Änderung neu */
interface ColorsResponse {
    colors: string;
}

let id: number;
let cp: Colorpicker;
let colorPopup: HTMLElement | null = null;
const addToOrderColors: string[] = [];
const fnNames: FunctionMap = {};

fnNames.click_addColor = () => {
    const template = document.getElementById("templateFarbe") as HTMLTemplateElement;
	const div = document.createElement("div");
    div.id = "selectColor";
	div.appendChild(template.content.cloneNode(true));

    cp = new Colorpicker(div.querySelector("#cpContainer"));
    const c = div.querySelector("canvas") as HTMLElement;
    c.style.margin = "auto";

    c.addEventListener("mouseup", colorPanelMouseUp);

    colorPopup = createPopup(div);

    const colorInputHex = document.querySelector("input.colorInput.jscolor") as HTMLInputElement;
    colorInputHex.addEventListener("change", checkHexCode);

    const sendColorBtn = div.querySelector('[data-fun="sendColor"]') as HTMLButtonElement;
    sendColorBtn.addEventListener("click", sendColor, false);
}

const colorPanelMouseUp = () => {
    const element = document.querySelector("input.colorInput.jscolor") as HTMLInputElement;

    if (!element) {
        return;
    }

    const hex = cp.color.toUpperCase();
    if (isHexValid(hex)) {
        element.value = hex;
        element.classList.add("outline-green-500");
        element.classList.remove("outline-red-500");
    } else {
        element.classList.remove("outline-green-500");
        element.classList.add("outline-red-500");
    }
}

/* js-classes bindet pro Element, neu gezeichnete Entfernen-Buttons brauchen daher eine neue Bindung */
const renderOrderColors = (html: string): void => {
    (document.getElementById("showColors") as HTMLElement).innerHTML = html;
    addBindings(fnNames);
}

fnNames.click_removeColor = (e: Event) => {
    const colorId = (e.currentTarget as HTMLElement).dataset.colorId;
    ajax.delete<ColorsResponse>(`/api/v1/order/${id}/colors/${colorId}`).then(r => {
        if (!r.success) {
            notifyFailure(r, "Die Farbe konnte nicht entfernt werden.");
            return;
        }
        renderOrderColors(r.data.colors);
    });
}

const toggleExistingColor = (card: HTMLElement): void => {
    const colorId = card.dataset.colorId;
    if (colorId === undefined) {
        return;
    }

    const selected = card.getAttribute("aria-pressed") !== "true";
    card.setAttribute("aria-pressed", String(selected));

    const index = addToOrderColors.indexOf(colorId);
    if (selected && index === -1) {
        addToOrderColors.push(colorId);
    } else if (!selected && index !== -1) {
        addToOrderColors.splice(index, 1);
    }
}

/* Auswahl „Aus Bestand“: mehrere vorhandene Farben anklicken und gemeinsam übernehmen */
fnNames.click_toggleCS = async () => {
    addToOrderColors.length = 0;

    const template = document.getElementById("templateExistingColor") as HTMLTemplateElement;
    const div = document.createElement("div");
    div.appendChild(template.content.cloneNode(true));
    colorPopup = createPopup(div);

    const existingColorsTemplate = await ajax.get<{ template: string }>(`/api/v1/template/colors/render`);
    const container = div.querySelector("[data-existing-colors]") as HTMLDivElement;
    container.innerHTML = existingColorsTemplate.data?.template ?? "";

    const sendColorsBtn = document.createElement("button");
    sendColorsBtn.className = "btn-primary";
    sendColorsBtn.textContent = "Ausgewählte übernehmen";
    sendColorsBtn.addEventListener("click", addSelectedColors, false);
    colorPopup.appendChild(sendColorsBtn);

    container.querySelectorAll<HTMLElement>(".singleColorContainer").forEach(card => {
        card.addEventListener("click", () => toggleExistingColor(card));
        card.addEventListener("keydown", (e: KeyboardEvent) => {
            if (e.key === "Enter" || e.key === " ") {
                e.preventDefault();
                toggleExistingColor(card);
            }
        });
    });
}

const closeColorPopup = (): void => {
    if (colorPopup) {
        closePopupFor(colorPopup);
        colorPopup = null;
    }
}

function addSelectedColors() {
    if (addToOrderColors.length === 0) {
        notification("Bitte mindestens eine Farbe auswählen.", "failure");
        return;
    }

    ajax.post<ColorsResponse>(`/api/v1/order/${id}/colors/multiple`, {
        "colors": JSON.stringify(addToOrderColors),
    }).then(r => {
        if (!r.success) {
            notifyFailure(r, "Die Farben konnten nicht übernommen werden.");
            return;
        }
        renderOrderColors(r.data.colors);
        addToOrderColors.length = 0;
        closeColorPopup();
        notification("", "success");
    });
}

/* legt eine neue Farbe an und ordnet sie dem Auftrag zu */
function sendColor() {
    const elements = Array.from(document.querySelectorAll<HTMLInputElement>("#selectColor .colorInput"));
    const empty = elements.find(el => el.value.trim() === "");
    if (empty) {
        notification("Bitte alle Felder ausfüllen.", "failure");
        empty.focus();
        return;
    }

    const data = elements.map(el => el.value.trim());
    ajax.post<ColorsResponse>(`/api/v1/order/${id}/colors/add`, {
        "colorName": data[0],
        "hexValue": data[3],
        "shortName": data[1],
        "producer": data[2],
    }).then(r => {
        if (!r.success) {
            notifyFailure(r, "Die Farbe konnte nicht angelegt werden.");
            return;
        }
        renderOrderColors(r.data.colors);
        closeColorPopup();
        notification("", "success");
    });
}

function checkHexCode(e: Event) {
    const el = e.currentTarget as HTMLInputElement;

    if (isHexValid(el.value)) {
        el.classList.add("outline-green-500");
        el.classList.remove("outline-red-500");
        return;
    }

    el.classList.remove("outline-green-500");
    el.classList.add("outline-red-500");
}

const isHexValid = (hex: string) => {
    return /^[0-9a-fA-F]{6}$/.test(hex);
}

fnNames.click_addSelectedColors = addSelectedColors;
fnNames.write_checkHexCode = checkHexCode;

export const initColors = (orderId: number) => {
    id = orderId;
    addBindings(fnNames);
}
