import { ajax } from "js-classes/ajax";

import { createCustomerPicker, type CustomerPicker, type PickedCustomer } from "../classes/customerPicker";
import { notifyFailure } from "../classes/feedback";
import { type TimeAssignment } from "../classes/timetracking";

type Activity = { id: number; name: string; hourlyRate: number | null; billable: boolean };
type Project = { id: number; name: string; customerId: number | null; customerName: string | null };
type OpenOrder = { id: number; title: string; customerId: number; customerName: string | null };
type Options = { activities: Activity[]; projects: Project[]; orders: OpenOrder[] };

/** Zuordnung mit den Namen dazu; die Namen braucht es, wenn ein Wert nicht (mehr) in den Auswahllisten steht */
export type AssignmentWithNames = TimeAssignment & {
    customerName?: string | null;
    orderTitle?: string | null;
    projectName?: string | null;
    activityName?: string | null;
};

/**
 * Felder für die Zuordnung (Kunde, Auftrag, Projekt, Tätigkeit, abrechenbar) innerhalb von root,
 * gefunden über data-assign="customer|order|project|activity|billable".
 * Genutzt für den Timer und im Dialog „Eintrag bearbeiten“; onChange meldet jede Änderung durch den Nutzer.
 *
 * Abhängigkeiten: ein Auftrag oder ein Projekt mit Kunde setzt den Kunden, ein Kunde filtert
 * Aufträge und Projekte, „abrechenbar“ folgt der Tätigkeit (bzw. ob ein Kunde dran hängt).
 */
export class TimeAssignmentForm {
    private customer: CustomerPicker;
    private order: HTMLSelectElement;
    private project: HTMLSelectElement;
    private activity: HTMLSelectElement;
    private billable: HTMLInputElement;

    private options: Options = { activities: [], projects: [], orders: [] };
    /** Werte des gesetzten Eintrags, die nicht in den Listen stehen (archiviert, schon abgerechnet) */
    private extra: { order: OpenOrder | null; project: Project | null; activity: Activity | null } = { order: null, project: null, activity: null };

    constructor(root: HTMLElement, private onChange: () => void = () => {}) {
        const field = <T extends HTMLElement>(name: string) => root.querySelector(`[data-assign="${name}"]`) as T;
        this.order = field<HTMLSelectElement>("order");
        this.project = field<HTMLSelectElement>("project");
        this.activity = field<HTMLSelectElement>("activity");
        this.billable = field<HTMLInputElement>("billable");
        this.customer = createCustomerPicker(field<HTMLInputElement>("customer"), customer => this.onCustomerChange(customer));

        this.order.addEventListener("change", () => this.onOrderChange());
        this.project.addEventListener("change", () => this.onProjectChange());
        this.activity.addEventListener("change", () => this.onActivityChange());
        this.billable.addEventListener("change", () => this.onChange());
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

    /** Felder auf eine gespeicherte Zuordnung setzen (löst onChange nicht aus) */
    async setValue(value: AssignmentWithNames) {
        this.extra = {
            order: value.orderId !== null && value.customerId !== null
                ? { id: value.orderId, title: value.orderTitle ?? "", customerId: value.customerId, customerName: value.customerName ?? null }
                : null,
            project: value.projectId !== null && value.projectName
                ? { id: value.projectId, name: value.projectName, customerId: null, customerName: null }
                : null,
            activity: value.activityId !== null && value.activityName
                ? { id: value.activityId, name: value.activityName, hourlyRate: null, billable: value.billable }
                : null,
        };
        this.customer.setValue(value.customerId !== null ? { id: value.customerId, name: value.customerName ?? `Kunde ${value.customerId}` } : null);
        await this.loadOptions();

        this.order.value = value.orderId !== null ? String(value.orderId) : "";
        this.project.value = value.projectId !== null ? String(value.projectId) : "";
        this.activity.value = value.activityId !== null ? String(value.activityId) : "";
        this.billable.checked = value.billable;
    }

    private async onCustomerChange(customer: PickedCustomer) {
        this.extra.order = null;
        await this.loadOptions();

        // Kunde entfernt: Auftrag und Kundenprojekt hängen an ihm, also mit entfernen
        if (customer === null) {
            this.order.value = "";
            const project = this.options.projects.find(p => p.id === this.selectedId(this.project));
            if (project?.customerId) this.project.value = "";
        }
        this.defaultBillable();
        this.onChange();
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
        this.onChange();
    }

    private async onProjectChange() {
        const project = this.options.projects.find(p => p.id === this.selectedId(this.project));

        // Projekt mit Kunde legt den Kunden fest; interne Projekte lassen ihn, wie er ist
        if (project?.customerId && project.customerId !== this.customer.getValue()?.id) {
            this.customer.setValue({ id: project.customerId, name: project.customerName ?? `Kunde ${project.customerId}` });
            await this.loadOptions();
        }
        this.defaultBillable();
        this.onChange();
    }

    private onActivityChange() {
        this.defaultBillable();
        this.onChange();
    }

    /** Vorgabe für "abrechenbar": von der Tätigkeit, ohne Tätigkeit abrechenbar, sobald ein Kunde dran hängt */
    private defaultBillable() {
        const activity = this.options.activities.find(a => a.id === this.selectedId(this.activity));
        this.billable.checked = activity ? activity.billable : this.customer.getValue() !== null;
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

        const orders = withExtra(r.data.orders, this.extra.order);
        const projects = withExtra(r.data.projects, this.extra.project);
        const activities = withExtra(r.data.activities, this.extra.activity);

        this.fill(this.order, "kein Auftrag", orders.map(o => ({
            value: o.id,
            label: customerId ? `${o.id} · ${o.title}` : `${o.id} · ${o.title} · ${o.customerName ?? ""}`,
            data: { customerId: String(o.customerId), customerName: o.customerName ?? "" },
        })));
        this.fill(this.project, "kein Projekt", projects.map(p => ({
            value: p.id,
            label: p === this.extra.project ? p.name : p.customerId === null ? `${p.name} (intern)` : `${p.name} · ${p.customerName ?? ""}`,
        })));
        this.fill(this.activity, "keine Tätigkeit", activities.map(a => ({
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

/** fügt einen Wert vorn an, wenn er nicht schon in der Liste steht */
const withExtra = <T extends { id: number }>(list: T[], extra: T | null): T[] => {
    return extra && !list.some(item => item.id === extra.id) ? [extra, ...list] : list;
}
