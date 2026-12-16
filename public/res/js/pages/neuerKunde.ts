import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"

import { FunctionMap } from "../types/types";

interface Tabs {
    company: HTMLElement;
    person: HTMLElement;
    companyForm: HTMLElement;
    privateForm: HTMLElement;
    current: HTMLElement;
}

let tabs: Tabs;

const fnNames: FunctionMap = {};

function initAddCustomer() {
    addBindings(fnNames);

    const company = document.getElementById("showCompanies") as HTMLElement;
    const person = document.getElementById("showPersons") as HTMLElement;

    tabs = {
        company,
        person,
        companyForm: document.getElementById("companyForm") as HTMLElement,
        privateForm: document.getElementById("privateForm") as HTMLElement,
        current: company,
    };

    company.addEventListener("click", () => selectTab(company));
    person.addEventListener("click", () => selectTab(person));
}

/** Umschalten zwischen Firma und Privatkunde: Zustand über aria-selected/is-active, Formulare nur über `hidden` */
function selectTab(tab: HTMLElement) {
    if (tabs.current == tab) {
        return;
    }

    const isCompany = tab == tabs.company;
    tabs.companyForm.classList.toggle("hidden", !isCompany);
    tabs.privateForm.classList.toggle("hidden", isCompany);

    [tabs.company, tabs.person].forEach(button => {
        const selected = button == tab;
        button.classList.toggle("is-active", selected);
        button.setAttribute("aria-selected", String(selected));
    });

    tabs.current = tab;
}

fnNames.click_sendCustomerData = () => {
    const isCompany = tabs.current == tabs.company;
    const form = document.getElementById(isCompany ? "cForm" : "pForm") as HTMLFormElement;

    const object: Record<string, FormDataEntryValue> = {};
    new FormData(form).forEach((value, key) => object[key] = value);
    object.type = isCompany ? "company" : "private";

    ajax.post<{ status: string; link: string }>(`/api/v1/customer`, object).then(r => {
        if (r.data?.status == "success") {
            location.href = r.data.link;
        }
    });
}

if (document.readyState !== 'loading' ) {
    initAddCustomer();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        initAddCustomer();
    });
}
