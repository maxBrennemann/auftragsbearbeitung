import { ajax } from "js-classes/ajax";
import { addBindings } from "js-classes/bindings"
import { DeviceDetector } from "js-classes/deviceDetector";

import { setCookie, getCookie } from "../global";
import { FunctionMap } from "../types/types";

interface LoginResponse {
    status: string;
    deviceKey: string;
    loginKey: string;
}

const fnNames: FunctionMap = {};

const input = (id: string) => document.getElementById(id) as HTMLInputElement;

/* Gerätedaten, mit denen der Server das Gerät für den Auto-Login wiedererkennt */
const deviceData = () => ({
    "userAgent": window.navigator.userAgent,
    "browser": DeviceDetector.getBrowser(),
    "os": DeviceDetector.getOS(),
    "isMobile": DeviceDetector.isMobile(),
    "isTablet": DeviceDetector.isMobileTablet(),
});

const init = () => {
    addBindings(fnNames);

    // Enter löst den Submit-Button aus (dessen Klick meldet an); das Formular selbst nicht absenden
    document.getElementById("loginForm")?.addEventListener("submit", e => e.preventDefault());

    if (input("isLoggedIn").value != "1") {
        autoLogin();
    }
}

fnNames.click_login = () => {
    if (input("autologin").checked) {
        setCookie("autologin", "on", 356);
    }

    ajax.post<LoginResponse>(`/api/v1/auth/login`, {
        "name": input("name").value,
        "password": input("password").value,
        "setAutoLogin": input("autologin").checked,
        "deviceKey": getCookie("deviceKey"),
        ...deviceData(),
    }).then(r => {
        // bei Fehlern (z. B. 401) ist r.data leer, deshalb ?. statt direktem Zugriff
        if (r.data?.status == "success") {
            setCookie("deviceKey", r.data.deviceKey, 356);
            setCookie("loginKey", r.data.loginKey, 28);
            location.reload();
        } else {
            (document.getElementById("loginStatus") as HTMLElement).innerHTML = "Falscher Benutzername oder falsches Passwort.";
        }
    });
}

const autoLogin = async () => {
    if (getCookie("autologin") != "on") {
        // kein automatischer Login eingerichtet: Hinweis samt Spinner ausblenden
        document.getElementById("autoLogin")?.classList.add("hidden");
        return;
    }

    const autologinCheckbox = input("autologin");
    autologinCheckbox.checked = true;

    const autoLoginData = await ajax.post<LoginResponse>(`/api/v1/auth/login/auto`, {
        "loginKey": getCookie("loginKey"),
        "deviceKey": getCookie("deviceKey"),
        "setAutoLogin": autologinCheckbox.checked,
        ...deviceData(),
    });

    const statusText = document.getElementById("autologinStatus") as HTMLElement;
    const spinner = document.getElementById("spinningStatus") as Element;

    if (autoLoginData.data?.status == "success") {
        const loginKey = autoLoginData.data.loginKey;
        setTimeout(function () {
            statusText.innerHTML = "Sie werden eingeloggt...";
            autologinCheckbox.checked = true;
            setCookie("loginKey", loginKey, 28);
            setCookie("autologin", "on", 356);
            location.reload();
        }, 1000);
    } else {
        console.log("auto login failed");
        spinner.classList.add("hidden");
        setTimeout(function () {
            statusText.innerHTML = "Bitte geben Sie Ihre Zugangsdaten ein.";
        }, 1000);
    }
}

if (document.readyState !== 'loading') {
    init();
} else {
    document.addEventListener('DOMContentLoaded', function () {
        init();
    });
}
