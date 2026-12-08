import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings";
import { notification } from "js-classes/notifications";

import { FunctionMap } from "../types/types";

import { escapeHtml, notifyFailure } from "./feedback";

const fnNames = {} as FunctionMap;
let fileUploadInfo = {} as Record<string, any>;

fnNames.write_fileUploader = async e => {
    const target = e.currentTarget;
    const type = target.dataset.type;
    const info = JSON.parse(JSON.stringify(fileUploadInfo[type] ?? []));

    const files = target.files;
    const location = info.location ?? "";
    delete info.location;

    await uploadFiles(files, location, info, type, target);
}

fnNames.drop_fileUploader = async e => {
    e.preventDefault();

    if (!e.dataTransfer.files) {
        return;
    }

    const files = e.dataTransfer.files;
    const target = e.currentTarget.querySelector("input");
    const type = target.dataset.type;
    const info = JSON.parse(JSON.stringify(fileUploadInfo[type] ?? []));
    const location = info.location ?? "";
    delete info.location;

    await uploadFiles(files, location, info, type, target);
}

fnNames.dragover_fileUploader = async e => {
    e.preventDefault();
}

/*
 * ajax.uploadFiles wirft bei Fehlern nicht, sondern liefert { success: false, error }. Früher wurde nur .then/.catch
 * ausgewertet: jeder Upload meldete „Gespeichert“ und löste „fileUploaded“ aus, auch bei abgelehntem Dateityp.
 * Jetzt: „fileUploaded“ nur, wenn mindestens eine Datei angekommen ist (Popups schließen sich nur dann, Logo/Favicon
 * werden nur dann ersetzt), abgelehnte Dateien werden mit Grund gemeldet (UploadHandler::sendResponse).
 */
const uploadFiles = async (files: FileList, location: string, info: any, type: string, target: HTMLInputElement) => {
    const r: any = await ajax.uploadFiles(files, location, info);
    target.value = "";

    if (!r.success) {
        target.dispatchEvent(new CustomEvent("fileUploadFailed", {
            "detail": { type, error: r.error },
            "bubbles": true,
        }));
        notifyFailure(r, "Der Upload ist fehlgeschlagen.");
        return;
    }

    target.dispatchEvent(new CustomEvent("fileUploaded", {
        "detail": { type, ...r.data },
        "bubbles": true,
    }));

    const uploaded = r.data?.files?.length ?? files.length;
    const rejected: string[] = r.data?.errors ?? [];
    const message = uploaded === 1 ? "1 Datei hochgeladen" : `${uploaded} Dateien hochgeladen`;

    if (rejected.length > 0) {
        /* teilweise geklappt: der Hinweis bleibt länger stehen, damit man die abgelehnten Dateien lesen kann */
        notification(escapeHtml(`${message}, ${rejected.length} abgelehnt: ${rejected.join(" ")}`), "warning", rejected.join("\n"), 15000);
    } else {
        notification(message, "success");
    }
}

export const initFileUploader = (data: any) => {
    fileUploadInfo = {
        ...fileUploadInfo,
        ...data,
    }
    addBindings(fnNames);
}
