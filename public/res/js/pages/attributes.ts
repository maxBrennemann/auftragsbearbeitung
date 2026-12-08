//@ts-nocheck

import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification } from "js-classes/notifications";

import { DragSortManager } from "../classes/DragSortManager";
import { notifyFailure } from "../classes/feedback";
import { clearInputs } from "../global";

let currentDraggedGroup = null;
let currentDraggedElement = null;
let currentIndex = null;

const fnNames = {};

function init() {
    addBindings(fnNames);
    initSortAttributeValues();
}

fnNames.click_btnAddValue = () => {
    const value = document.getElementById("newVal").value;
    const attribute = document.getElementById("selectAttribute").value;

    ajax.post(`/api/v1/attribute/${attribute}/value`, {
        "value": value,
    }).then(r => {
        const li = document.querySelector(".attributeValueGroups li");
        const liClone = li.cloneNode(true);
        liClone.querySelector("span").innerText = value;
        liClone.dataset.id = r.data.id;

        const ul = document.getElementById("attributeValues_" + attribute);
        ul.appendChild(liClone);

        const group = ul.closest(".attributeValueGroups");
        if (group && group._dragSortInstance) {
            group._dragSortInstance.bindNewItem(liClone);
        }
    }).catch((error) => {
        console.error(error);
    });
}

fnNames.click_btnAddAttribute = () => {
    const name = document.getElementById("newName").value;
    const descr = document.getElementById("descr").value;

    ajax.post(`/api/v1/attribute`, {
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
        const divClone = div.cloneNode(true);

        const dataElements = divClone.querySelectorAll(`[data-id]`)
        dataElements[0].dataset.id = r.data.id;
        dataElements[1].dataset.id = r.data.id;
        dataElements[2].dataset.id = r.data.id;

        dataElements[0].value = name;
        dataElements[1].value = descr;
        dataElements[2].id = "attributeValues_" + r.data.id;

        dataElements[2].innerHTML = "";

        // Kopie tatsächlich einfügen und in der Auswahl für neue Werte anbieten
        div.parentElement.appendChild(divClone);
        const option = document.createElement("option");
        option.value = r.data.id;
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
    document.querySelectorAll(".attributeValueGroups").forEach(group => {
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

        /* quickfix -> rather store it globally or add it to typescript HTMLElement here */
        group._dragSortInstance = sorter;
    });
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
