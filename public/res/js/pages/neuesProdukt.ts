import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { notification } from "js-classes/notifications";

import { createPopup } from "../classes/helpers";
import { FunctionMap } from "../types/types";

const fnNames: FunctionMap = {};

const inputValue = (id: string) => (document.getElementById(id) as HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement).value;

const init = () => {
    addBindings(fnNames);
}

fnNames.click_cancel = () => {
    window.history.go(-1);
}

function sendSource() {
    const name = inputValue("sourceName");
    const desc = inputValue("sourceDescription");

    ajax.post<{ id: number }>("/api/v1/product/source", {
        name: name,
        desc: desc
    }).then(r => {
        if (r.data?.id) {
            notification(`Quelle ${r.data.id} hinzugefügt`, "success");
            const source = document.getElementById("source") as HTMLSelectElement;
            const option = document.createElement("option");
            option.value = String(r.data.id);
            option.innerHTML = name;
            source.insertBefore(option, source.lastChild);
        } else {
            notification(`Quelle nicht hinzugefügt`, "failure", JSON.stringify(r.data));
        }
    });
}

fnNames.write_addSource = (e: Event) => {
    if ((e.target as HTMLSelectElement).value != "addNew") {
        return;
    }

    const template = document.getElementById("addSource") as HTMLTemplateElement;
    const div = document.createElement("div");
    div.appendChild(template.content.cloneNode(true));
    const settingsContainer = createPopup(div);

    const btnSaveSource = document.createElement("button");
    btnSaveSource.classList.add("btn-primary");
    btnSaveSource.innerHTML = "Speichern";
    btnSaveSource.addEventListener("click", () => {
        sendSource();
    });

    settingsContainer.appendChild(btnSaveSource);
    settingsContainer.addEventListener("closePopup", () => {
        (document.getElementById("source") as HTMLSelectElement).value = "-1";
    })
}

fnNames.click_save = () => {
    const title = inputValue("productName");
    const brand = inputValue("productBrand");
    const category = inputValue("category");
    const source = inputValue("source");
    const price = inputValue("productPrice");
    const purchasePrice = inputValue("purchasingPrice");
    const description = inputValue("productDescription");

    if (title == ""
        || brand == ""
        || source == ""
        || price == ""
        || purchasePrice == ""
        || description == ""
        || category == "") {
        return;
    }

    ajax.post<{ id: number }>("/api/v1/product", {
        title: title,
        brand: brand,
        category: category,
        source: source,
        price: price.replace(",", "."),
        purchasePrice: purchasePrice.replace(",", "."),
        description: description,
    }).then(r => {
        window.location.href = `produkt?id=${r.data?.id}`;
    });
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
