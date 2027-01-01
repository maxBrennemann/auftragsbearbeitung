/* Gibt ein Click-Handler ein Promise zurück, sperrt js-classes den Button bis zum Ende (Doppelklick-Schutz). */
export type FunctionMap = Record<string, (...args: any[]) => void | Promise<unknown>>;

export interface TableHeader {
    key: string;
    label: string;
    /** Spaltenausrichtung; "right" für Beträge und Mengen (Kopf und Zellen rechtsbündig) */
    align?: "left" | "right";
}

export interface TableOptions {
    primaryKey: string;
    hide: string[];
    hideOptions: string[];
    styles: {
        table?: {
            className: string[];
        };
        thead?: {
            className: string[];
        };
        key?: {
            [key: string]: string[];
        };
        sum?: {
            [key: string]: string[];
        };
    };
    conditions?: Record<string, string | number>;
    joins?: Record<string, string | number>;
    autoSort: boolean;
    /** Zellen werden zu Links: href = link + Wert des Primärschlüssels */
    link?: string;
    /** Summenzeile; format "EUR" formatiert als Währung, ohne format wird die Zahl roh ausgegeben */
    sum?: { key: string; format?: string }[];
    /** zusätzlich je Zeile ausgeblendete Aktionen (z. B. gesperrte Posten ohne Bearbeiten/Löschen) */
    rowHideOptions?: (row: TableRow) => string[];
}

/** Eine Tabellenzeile: Spaltenschlüssel → Zellinhalt (wird als HTML eingesetzt) */
export type TableRow = Record<string, unknown>;
