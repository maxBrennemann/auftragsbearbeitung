import { ajax } from "js-classes/ajax";

export type PickedCustomer = { id: number; name: string } | null;

export type CustomerPicker = {
    getValue: () => PickedCustomer;
    /** setzt die Auswahl, ohne onChange auszulösen */
    setValue: (customer: PickedCustomer) => void;
    setDisabled: (disabled: boolean) => void;
};

type SearchResult = { customers: { id: number; name: string; email: string }[] };

let pickerCount = 0;

/**
 * Kundensuche als Eingabefeld mit Vorschlagsliste (Pfeiltasten, Enter, Escape).
 * Das Eingabefeld braucht ein Elternelement mit position: relative für die Liste.
 * Leeren des Feldes entfernt die Auswahl.
 */
export const createCustomerPicker = (input: HTMLInputElement, onChange: (customer: PickedCustomer) => void): CustomerPicker => {
    const listId = `customerPickerList${++pickerCount}`;
    const list = document.createElement("div");
    list.id = listId;
    list.className = "menu-panel absolute left-0 top-full z-30 mt-1 w-full max-h-64 overflow-y-auto hidden";
    list.setAttribute("role", "listbox");
    input.insertAdjacentElement("afterend", list);

    input.setAttribute("role", "combobox");
    input.setAttribute("aria-autocomplete", "list");
    input.setAttribute("aria-expanded", "false");
    input.setAttribute("aria-controls", listId);
    input.autocomplete = "off";

    let selected: PickedCustomer = null;
    let results: { id: number; name: string }[] = [];
    let highlighted = -1;
    let debounce: number | undefined;
    let requestNo = 0;

    const close = () => {
        list.classList.add("hidden");
        input.setAttribute("aria-expanded", "false");
        input.removeAttribute("aria-activedescendant");
        highlighted = -1;
    }

    const render = () => {
        list.replaceChildren();

        if (results.length === 0) {
            const empty = document.createElement("div");
            empty.className = "px-2.5 py-1.5 text-sm text-text-muted";
            empty.textContent = "Kein Kunde gefunden";
            list.append(empty);
        }

        results.forEach((customer, index) => {
            const option = document.createElement("div");
            option.id = `${listId}-${index}`;
            option.className = "menu-item";
            option.setAttribute("role", "option");
            option.setAttribute("aria-selected", String(index === highlighted));
            option.textContent = customer.name;
            // mousedown statt click: sonst schließt blur die Liste vorher
            option.addEventListener("mousedown", e => {
                e.preventDefault();
                choose(customer);
            });
            list.append(option);
        });

        list.classList.remove("hidden");
        input.setAttribute("aria-expanded", "true");
        if (highlighted >= 0) {
            input.setAttribute("aria-activedescendant", `${listId}-${highlighted}`);
            document.getElementById(`${listId}-${highlighted}`)?.scrollIntoView({ block: "nearest" });
        } else {
            input.removeAttribute("aria-activedescendant");
        }
    }

    const choose = (customer: PickedCustomer) => {
        close();
        const changed = customer?.id !== selected?.id;
        selected = customer;
        input.value = customer?.name ?? "";
        if (changed) onChange(customer);
    }

    const search = async (query: string) => {
        const current = ++requestNo;
        const r = await ajax.get<SearchResult>("/api/v1/customer/search-simple", { query });
        // ältere Antworten verwerfen, wenn inzwischen weitergetippt wurde
        if (current !== requestNo || !r.success) return;

        results = r.data.customers.map(c => ({ id: Number(c.id), name: c.name }));
        highlighted = results.length > 0 ? 0 : -1;
        render();
    }

    input.addEventListener("input", () => {
        clearTimeout(debounce);
        const query = input.value.trim();
        if (query === "") {
            requestNo++;
            close();
            return;
        }
        debounce = window.setTimeout(() => search(query), 250);
    });

    input.addEventListener("keydown", e => {
        const open = !list.classList.contains("hidden");
        switch (e.key) {
            case "ArrowDown":
            case "ArrowUp":
                if (!open || results.length === 0) return;
                e.preventDefault();
                highlighted = (highlighted + (e.key === "ArrowDown" ? 1 : -1) + results.length) % results.length;
                render();
                break;
            case "Enter":
                if (open && highlighted >= 0) {
                    e.preventDefault();
                    choose(results[highlighted]);
                }
                break;
            case "Escape":
                if (open) {
                    e.preventDefault();
                    close();
                }
                break;
        }
    });

    input.addEventListener("blur", () => {
        clearTimeout(debounce);
        requestNo++;
        close();
        // leeres Feld = keine Auswahl; sonst halb getippten Text auf die Auswahl zurücksetzen
        if (input.value.trim() === "") {
            choose(null);
        } else {
            input.value = selected?.name ?? "";
        }
    });

    return {
        getValue: () => selected,
        setValue: customer => {
            selected = customer;
            input.value = customer?.name ?? "";
        },
        setDisabled: disabled => {
            input.disabled = disabled;
        },
    };
}
