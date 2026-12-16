import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification } from "js-classes/notifications";

import { DragSortManager } from "../classes/DragSortManager";
import { notifyFailure } from "../classes/feedback";
import { clearInputs } from "../global";
import { FunctionMap } from "../types/types";

const fnNames: FunctionMap = {};

/* Sortierer je Werteliste, damit neu angelegte Werte nachträglich ziehbar gemacht werden können */
const sorters = new WeakMap<Element, DragSortManager>();

const inputValue = (id: string) => (document.getElementById(id) as HTMLInputElement | HTMLSelectElement).value;

function init() {
    addBindings(fnNames);
    initSortAttributeValues();
}

fnNames.click_btnAddValue = () => {
    const value = inputValue("newVal");
    const attribute = inputValue("selectAttribute");

    ajax.post<{ id: number }>(`/api/v1/attribute/${attribute}/value`, {
        "value": value,
    }).then(r => {
        const li = document.querySelector(".attributeValueGroups li") as HTMLLIElement;
        const liClone = li.cloneNode(true) as HTMLLIElement;
        (liClone.querySelector("span") as HTMLSpanElement).innerText = value;
        liClone.dataset.id = String(r.data?.id);

        const ul = document.getElementById("attributeValues_" + attribute) as HTMLUListElement;
        ul.appendChild(liClone);

        const group = ul.closest(".attributeValueGroups");
        if (group) {
            sorters.get(group)?.bindNewItem(liClone);
        }
    }).catch((error) => {
        console.error(error);
    });
}

fnNames.click_btnAddAttribute = () => {
    const name = inputValue("newName");
    const descr = inputValue("descr");

    ajax.post<{ id: number }>(`/api/v1/attribute`, {
        "name": name,
        "descr": descr,
    }).then(r => {
        notification("", "success");

        const div = document.querySelector(".singleAttribute");
        if (div == null) {
            // erste Eigenschaft überhaupt: keine Vorlage zum Kopieren vorhanden
            window.location.reload();
            return;
        }
        const divClone = div.cloneNode(true) as HTMLElement;
        const id = String(r.data?.id);

        // Reihenfolge laut attributes.php: Name, Beschreibung, Werteliste
        const [nameInput, descrInput, valueList] = divClone.querySelectorAll<HTMLElement>(`[data-id]`) as unknown as [HTMLInputElement, HTMLInputElement, HTMLUListElement];
        nameInput.dataset.id = id;
        descrInput.dataset.id = id;
        valueList.dataset.id = id;

        nameInput.value = name;
        descrInput.value = descr;
        valueList.id = "attributeValues_" + id;

        valueList.innerHTML = "";

        // Kopie tatsächlich einfügen und in der Auswahl für neue Werte anbieten
        div.parentElement?.appendChild(divClone);
        const option = document.createElement("option");
        option.value = id;
        option.textContent = name;
        document.getElementById("selectAttribute")?.appendChild(option);
    }).catch((error) => {
        console.error(error);
    });
}

fnNames.click_btnAbortAttribute = () => {
    clearInputs({
        "ids": [
            "newName",
            "descr",
        ],
    });
}

function initSortAttributeValues() {
    document.querySelectorAll<HTMLElement>(".attributeValueGroups").forEach(group => {
        const sorter = new DragSortManager(group, {
            "itemSelector": "li",
            "onOrderChange": (positions, groupEl) => {
                ajax.put(`/api/v1/attribute/${groupEl.dataset.id}/positions`, {
                    positions: JSON.stringify(positions),
                }).then((r) => {
                    /* ajax wirft nicht: ohne Prüfung meldete auch ein Fehler „Gespeichert“ */
                    if (r.success) {
                        notification("", "success");
                    } else {
                        notifyFailure(r, "Die Reihenfolge konnte nicht gespeichert werden.");
                    }
                });
            }
        });

        sorters.set(group, sorter);
    });
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
