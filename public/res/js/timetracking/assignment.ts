import { ajax } from "js-classes/ajax";

import { createCustomerPicker, type CustomerPicker, type PickedCustomer } from "../classes/customerPicker";
import { notifyFailure } from "../classes/feedback";
import { type ActiveTimer, type TimeAssignment, getActiveTimer, setActiveTimer } from "../classes/timetracking";

type Activity = { id: number; name: string; hourlyRate: number | null; billable: boolean };
type Project = { id: number; name: string; customerId: number | null; customerName: string | null };
type OpenOrder = { id: number; title: string; customerId: number; customerName: string | null };
type Options = { activities: Activity[]; projects: Project[]; orders: OpenOrder[] };

/**
 * Zuordnung auf der Zeiterfassungsseite: Kunde, Auftrag, Projekt, Tätigkeit, abrechenbar.
 * Ohne laufenden Timer ist das nur die Vorauswahl für den nächsten Start;
 * läuft ein Timer, wird jede Änderung sofort an ihm gespeichert.
 */
export class TimeAssignmentForm {
    private customer: CustomerPicker;
    private order: HTMLSelectElement;
    private project: HTMLSelectElement;
    private activity: HTMLSelectElement;
    private billable: HTMLInputElement;

    private options: Options = { activities: [], projects: [], orders: [] };
    /** Timer, dessen Zuordnung zuletzt in die Felder übernommen wurde */
    private shownTimerId: number | null = null;
    /** Text für Kunde, Auftrag, Projekt eines Timers, falls sie nicht (mehr) in den offenen Listen stehen */
    private extraOrder: OpenOrder | null = null;

    constructor() {
        this.order = document.getElementById("ttOrder") as HTMLSelectElement;
        this.project = document.getElementById("ttProject") as HTMLSelectElement;
        this.activity = document.getElementById("ttActivity") as HTMLSelectElement;
        this.billable = document.getElementById("ttBillable") as HTMLInputElement;
        this.customer = createCustomerPicker(
            document.getElementById("ttCustomer") as HTMLInputElement,
            customer => this.onCustomerChange(customer),
        );

        this.order.addEventListener("change", () => this.onOrderChange());
        this.project.addEventListener("change", () => this.onProjectChange());
        this.activity.addEventListener("change", () => this.onActivityChange());
        this.billable.addEventListener("change", () => this.save());
    }

    async init() {
        await this.loadOptions();
    }

    /** aktuelle Auswahl, so wie sie an den Server geht */
    getValue(): TimeAssignment {
        return {
            customerId: this.customer.getValue()?.id ?? null,
            orderId: this.selectedId(this.order),
            projectId: this.selectedId(this.project),
            activityId: this.selectedId(this.activity),
            billable: this.billable.checked,
        };
    }

    /** wird bei jeder Timer-Änderung aufgerufen; übernimmt die Zuordnung nur, wenn ein anderer Timer angezeigt wird */
    async showTimer(timer: ActiveTimer) {
        if (timer === null) {
            this.shownTimerId = null;
            return;
        }
        if (timer.id === this.shownTimerId) return;
        this.shownTimerId = timer.id;

        this.extraOrder = timer.orderId !== null && timer.customerId !== null
            ? { id: timer.orderId, title: timer.orderTitle ?? "", customerId: timer.customerId, customerName: timer.customerName }
            : null;
        this.customer.setValue(timer.customerId !== null ? { id: timer.customerId, name: timer.customerName ?? `Kunde ${timer.customerId}` } : null);
        await this.loadOptions();

        this.order.value = timer.orderId !== null ? String(timer.orderId) : "";
        this.project.value = timer.projectId !== null ? String(timer.projectId) : "";
        this.activity.value = timer.activityId !== null ? String(timer.activityId) : "";
        this.billable.checked = timer.billable;
    }

    private async onCustomerChange(customer: PickedCustomer) {
        this.extraOrder = null;
        await this.loadOptions();

        // Kunde entfernt: Auftrag und Kundenprojekt hängen an ihm, also mit entfernen
        if (customer === null) {
            this.order.value = "";
            const project = this.options.projects.find(p => p.id === this.selectedId(this.project));
            if (project?.customerId) this.project.value = "";
        }
        this.defaultBillable();
        this.save();
    }

    private async onOrderChange() {
        const option = this.order.selectedOptions[0];
        const customerId = Number(option?.dataset.customerId ?? 0);

        // Auftrag legt den Kunden fest
        if (customerId > 0 && customerId !== this.customer.getValue()?.id) {
            this.customer.setValue({ id: customerId, name: option.dataset.customerName ?? `Kunde ${customerId}` });
            await this.loadOptions();
        }
        this.defaultBillable();
        this.save();
    }

    private async onProjectChange() {
        const project = this.options.projects.find(p => p.id === this.selectedId(this.project));

        // Projekt mit Kunde legt den Kunden fest; interne Projekte lassen ihn, wie er ist
        if (project?.customerId && project.customerId !== this.customer.getValue()?.id) {
            this.customer.setValue({ id: project.customerId, name: project.customerName ?? `Kunde ${project.customerId}` });
            await this.loadOptions();
        }
        this.defaultBillable();
        this.save();
    }

    private onActivityChange() {
        this.defaultBillable();
        this.save();
    }

    /** Vorgabe für "abrechenbar": von der Tätigkeit, ohne Tätigkeit abrechenbar, sobald ein Kunde dran hängt */
    private defaultBillable() {
        const activity = this.options.activities.find(a => a.id === this.selectedId(this.activity));
        this.billable.checked = activity ? activity.billable : this.customer.getValue() !== null;
    }

    /** speichert die Zuordnung am laufenden Timer; ohne Timer bleibt sie Vorauswahl */
    private async save() {
        const timer = getActiveTimer();
        if (timer === null) return;

        const r = await ajax.post<{ timer: ActiveTimer }>(`/api/v1/time-tracking/${timer.id}/assign`, this.getValue());
        if (!r.success) {
            notifyFailure(r, "Die Zuordnung konnte nicht gespeichert werden.");
            // Felder wieder auf den gespeicherten Stand bringen
            this.shownTimerId = null;
            this.showTimer(getActiveTimer());
            return;
        }

        // gleiche Timer-ID: showTimer überschreibt die Felder nicht
        setActiveTimer(r.data.timer);
    }

    /** lädt die Listen (für den gewählten Kunden gefiltert) und behält die Auswahl, wo sie noch passt */
    private async loadOptions() {
        const customerId = this.customer.getValue()?.id;
        const r = await ajax.get<Options>("/api/v1/time-tracking/options", customerId ? { customerId } : {});
        if (!r.success) {
            notifyFailure(r, "Die Auswahllisten konnten nicht geladen werden.");
            return;
        }
        this.options = r.data;

        const orders = [...r.data.orders];
        if (this.extraOrder && !orders.some(o => o.id === this.extraOrder?.id)) {
            orders.unshift(this.extraOrder);
        }

        this.fill(this.order, "kein Auftrag", orders.map(o => ({
            value: o.id,
            label: customerId ? `${o.id} · ${o.title}` : `${o.id} · ${o.title} · ${o.customerName ?? ""}`,
            data: { customerId: String(o.customerId), customerName: o.customerName ?? "" },
        })));
        this.fill(this.project, "kein Projekt", r.data.projects.map(p => ({
            value: p.id,
            label: p.customerId === null ? `${p.name} (intern)` : `${p.name} · ${p.customerName ?? ""}`,
        })));
        this.fill(this.activity, "keine Tätigkeit", r.data.activities.map(a => ({
            value: a.id,
            label: a.name,
        })));
    }

    private fill(select: HTMLSelectElement, emptyLabel: string, items: { value: number; label: string; data?: Record<string, string> }[]) {
        const previous = select.value;

        const empty = new Option(emptyLabel, "");
        const options = items.map(item => {
            const option = new Option(item.label, String(item.value));
            Object.assign(option.dataset, item.data ?? {});
            return option;
        });
        select.replaceChildren(empty, ...options);

        // Auswahl behalten, wenn es sie in der neuen Liste noch gibt (sonst leer)
        select.value = items.some(i => String(i.value) === previous) ? previous : "";
    }

    private selectedId(select: HTMLSelectElement): number | null {
        const id = Number(select.value);
        return id > 0 ? id : null;
    }
}
