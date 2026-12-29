<?php

/*
 * Änderungsprotokoll.
 * Neue Version oben ergänzen. Ein Eintrag ist entweder ein Text oder [Text, [Unterpunkte]].
 * Texte dürfen einfaches HTML enthalten (z. B. <code>), die Navigation wird automatisch erzeugt.
 */
$changelog = [
	"1.4.0" => [
		["Angebote", [
			"Angebotsseite neu aufgebaut: Status und Verlauf oben, große Summenübersicht",
			"Neue Felder für Leistungsdatum und Anfrage-/Bestellnummer des Kunden",
			"Angebotsdatum und Gültigkeit werden gespeichert und im PDF ausgegeben",
			"Übersichtlichere Angebotsliste",
			"Im Auftrag wird das verknüpfte Angebot angezeigt",
		]],
		["Rechnungen", [
			"Leistungsdatum kann als Hinweis \"entspricht dem Rechnungsdatum\" angegeben werden (Standard für neue Rechnungen)",
			"Reihenfolge der Rechnungsposten lässt sich wieder speichern",
		]],
		["Mahnwesen und E-Mail", [
			"Senden-Button bei offenen Rechnungen besser sichtbar, mit Anzeige der nächsten Stufe",
			"Zahlungserinnerung ohne Zahlungsziel",
			"PDF-Dateinamen und Anhänge enden immer auf .pdf",
			"Umlaute in E-Mails werden korrekt dargestellt",
		]],
		["Sicherheit", [
			"Anmeldung wird nach mehreren Fehlversuchen vorübergehend gesperrt",
			"Sitzungs-Cookie abgesichert, fremde Seitenaufrufe auf die API werden blockiert",
		]],
		["Fehlerbehebungen", [
			"Externe Zahlungsmeldungen markieren die richtige Rechnung als bezahlt",
			"Gewählter Ansprechpartner wird im Auftrag angezeigt",
			"Statusmeldungen erscheinen auch ohne HTTPS",
		]],
	],
	"1.3.0" => [
		["Angebote grundlegend überarbeitet", [
			"Neue Angebotsverwaltung mit Angebotsnummer, Gültigkeit und Status",
			"Angebote können per E-Mail versendet werden",
			"Abgelaufene Angebote laufen automatisch ab",
			"Adress- und Ansprechpartnerauswahl sowie kundenbezogene Kopfzeilen",
		]],
		["Rechnungswesen erweitert", [
			"Gutschriften können erstellt, verwaltet, als PDF erzeugt und per E-Mail versendet werden",
			"Rechnungen können storniert werden - mit Stornogrund, optionaler Benachrichtigung und zugehöriger Storno-Gutschrift",
			"Stornierte Rechnungen werden gesondert angezeigt und aus Auswertungen ausgeschlossen",
			"Leistungsdatum kann als Datum oder Kalenderwoche angegeben und ein- und ausgeblendet werden",
			"Rechnungsposten mit verbessertem Drag-and-Drop und überarbeiteter Verwaltung",
		]],
		"Lieferscheine und Zahlungserinnerungen als PDF hinzugefügt, Zahlungserinnerungen können versendet werden",
		["Dokumenttexte und Layouts vereinheitlicht", [
			"Gemeinsamer Baustein-Mechanismus für Rechnungen und Angebote",
			"Texte können hinzugefügt, bearbeitet und gelöscht werden",
			"Reihenfolge der Bausteine per Drag-and-Drop anpassbar",
		]],
		["Statistik überarbeitet", [
			"Neues Dashboard mit Umsatz- und Auftragsentwicklung, Zahlungsdauern, offenen Rechnungen, Auftrags-Pipeline und Top-Kunden",
			"Stichtag für historische Rechnungsdaten konfigurierbar",
		]],
		"E-Mail-Versand über SMTP konfigurierbar (Host, Port, Benutzer, Passwort, Absender), Passwort verschlüsselt gespeichert",
		"Kontoinhaber in den Firmeneinstellungen und auf den PDFs ergänzt",
		"Dateien können gelöscht werden, Bildvorschau für Aufträge überarbeitet",
		"Zugriff auf generierte Dokumente und Backups nur noch für angemeldete Nutzer",
		"PrestaShop-Anbindung entfernt, da nicht mehr benötigt",
		"Sicherheitsupdates der Docker-Images (CVE-2026-109618, CVE-2026-109619)",
		"Diverse Fehlerbehebungen",
	],
	"1.2.3" => [
		["Einstellungen grundlegend überarbeitet", [
			"Neue zentrale Einstellungsverwaltung, alte Einstellungen ersetzt",
			"Parameterverwaltung in die Tools ausgelagert",
		]],
		["API-Zugriff über Bearer-Token", [
			"Token-Verwaltung über die Konsole",
			"Rechnungen können über die API als bezahlt markiert werden",
		]],
		["E-Mail-Versand für Rechnungen implementiert", [
			"Rechnungen können direkt versendet werden",
			"Standard-Absenderadresse für den Sammelversand hinterlegbar",
		]],
		"Bearbeitungsschritte können bearbeitet und gelöscht werden, Benachrichtigungen werden dabei bereinigt",
		"Neue Log-Tabelle zur Nachverfolgung",
		"Kunden können gelöscht werden",
		"Mehrwertsteuersatz kann konfiguriert werden, Rechnungsberechnung angepasst",
		"Favicon kann hochgeladen werden, Favicon-Prozess überarbeitet",
		"Standard-Bilder und Icons können gelöscht werden",
		["Diverse Fehlerbehebungen", [
			"Benachrichtigungen und automatische Bezahlt-Einstellung korrigiert",
			"Fehler in Tabellen, Autologin und Zeiterfassung behoben",
			"SQL-Injection geschlossen",
			"CSP-Fehler bei offenen Rechnungen behoben",
		]],
		"Abhängigkeiten und Docker-Images aktualisiert, PHPUnit auf Version 12 angehoben",
	],
	"1.2.2" => [
		["Interne Dateistruktur angepasst", [
			"Vite Build wird nun statt Webpack verwendet",
			"Minify Status entfernt, in Production wird immer alles gebundelt",
			"Mehrere Konfigurationsdateien in <code>.config</code> abgelegt",
			"Dateibaum verschlankt",
		]],
		["Lokale Entwicklungsumgebung angepasst", [
			"XDebug integriert",
			"Vite Hot Reloading",
			"Tailwind Hot Reloading",
			"Makefile hinzugefügt",
			"TypeScript in Entwicklung eingebunden und JavaScript ersetzt",
		]],
		["Diverse Bugfixes", [
			"Circle Dependencies entfernt, da es Probleme mit dem Hotreloading gab",
			"Termin kann wieder nachträglich gesetzt werden",
			"Fehler in Nummernvergabe für Rechnungen behoben",
			"Rechnungssumme neu implementiert, da fehlerhaft",
			"Bearbeitung von Rechnungsposten neu implementiert",
		]],
		"Benachrichtigungen grundlegend überarbeitet und alte Alternativen ersetzt",
		"Aufträge können einem anderen Kunden zugewiesen werden",
	],
	"1.2.1" => [
		"Rechnungsstellung Fehlerbehebungen",
		"Bilder können jetzt immer in einer Vorschau angeschaut werden",
		"Neuer Upload Handler und neues Dateimanagementsystem",
		"Suche überarbeitet und neue Suche integriert",
		"Prestashop Anbindung weiter überarbeitet",
		"Prestashop Upload wird von einem CronTask übernommen",
		["Lokale Entwicklungsumgebung angepasst", [
			"NGINX hat Apache ersetzt",
			"HTTPS Verschlüsselung mit Zertifikat für localhost",
			"h2 Protokoll",
			"Neue Konsolenfunktionen eingebaut",
		]],
	],
	"1.2.0" => [
		"Rechnungsstellung überarbeitet",
		"Neuer Tabellengenerator",
		"Neuer Listengenerator - alte Listen wurden komplett entfernt",
		"JavaScript wird nun vollständig über Module eingebunden",
		"Integration von TailwindCSS",
		"Diverse Fehlerbehebungen",
		"Auslagerung von Klassen in eigene Projekte",
		"Neues API Design",
		"Neue Benachrichtigungen",
		"Tabellengenerator und Bulkactions für das Backend",
		"CronManager eingeführt",
		"Namespaces im Backend eingeführt",
		"Neuer TemplateController",
	],
	"1.1.18" => [
		"Auftragstypen können ergänzt werden",
		"Neue Nutzerübersicht mit Verlauf",
		"ChatGPT Integration zum Generieren von Artikelbeschreibungen",
		"Facebook Export der Produkte über eine CSV Datei möglich",
		"Aufbau von CI/CD Prozess",
		"Designanpassungen",
		"Integration von Webpack, damit JavaScript Module richtig gebundelt werden können",
		"JavaScript wurde modularisiert",
		"Archivierung von Aufträgen kann rückgängig gemacht werden",
		"Bildreihenfolge kann nun bearbeitet werden",
		"Kategorien können gespeichert werden und es werden Vorschläge von ChatGPT generiert",
		"Bezahldatum und Bezahlweise für Rechnungen können hinterlegt werden",
		"Diverse Fehlerbehebungen",
	],
	"1.1.17" => [
		["Produktexport für Prestashop wurde integriert", [
			"Aufkleber, Wandtattoos und Textilien können automatisch generiert werden",
			"Es kann eine Liste der Produkte mit Motivnummer erstellt werden",
			"Facebook-Export vorhanden",
		]],
		"Upgrade Seite wurde hinzugefügt, um Datenbankupdates einfacher zu gestalten (/upgrade)",
		"Tagmanager wurde eingeführt",
		"Neuer Image-Upload für Motive",
		"Listensortierung wird gespeichert und funktioniert zuverlässig",
		"Erstes System zur Zeiterfassung hinzugefügt",
		"CSS und JS Minifier hinzugefügt",
		"Diverse Fehlerbehebungen",
	],
	"1.1.16" => [
		"Fehlerbehebungen",
		"Einkaufspreis wird in Gesamtpreis und Einzelpreis angezeigt",
		"Postenbearbeitung wurde überarbeitet - funktioniert jetzt fehlerfrei",
		"Die Postenreihenfolge kann nun bearbeitet werden",
		"Auftragsseite: Daten bei Auftragsstellung und Termin nun in gängigem Format",
		"Produktsuche wurde verbessert",
		"Benachrichtigungsmenü ist übersichtlicher",
		"Mobile Ansicht wurde optimiert",
		"Link zum neuen Textilkonfigurator wurde hinzugefügt",
		"Verbesserungen aus den Vorschlägen",
		"Drag and Drop für Dateiupload hinzugefügt",
		"Autologin eingeführt",
	],
	"1.1.15" => [
		"Erweiterte Zeiterfassung nun um Datum ergänzt. Felder werden bereinigt, wenn die Zeiten an den Server geschickt werden.",
		"Wenn Posten oder Bearbeitungsschritte gelöscht werden, wird das im Auftragsverlauf vermerkt",
		"Fehlerbehebungen",
		["Rechnungen:", [
			"Ohne Berechnung steht nun automatisch auf der Rechnung",
			"Zahlbar sofort ohne weitere Abzüge steht nun auf der Rechnung",
			"Auftragsnummer steht auf der Rechnung",
		]],
		"SQL File kann nun heruntergeladen werden, dient als vorläufige Backup Lösung",
		"Globale Suchfunktion wurde hinzugefügt",
		"Attributeerstellung wurde vereinfacht",
		"Leistung und Produkte werden zusammengeführt - noch in Arbeit",
	],
	"1.1.14" => [
		"Diagramm \"Umsatz pro Monat\" wird nun aufgrund des Fertigstellungsdatums generiert",
		"Externe Javascript Dateien können nun via PHP eingebunden werden",
		"Posten können nun direkt der Rechnung hinzugefügt werden",
		"Textfelder werden nun automatisch größer, wenn der Text das Zeilenende erreicht",
		"Auftragsbeschreibung und Auftragsbezeichnung haben ein neues Interface bekommen",
		"Rechnungsformular wird nun vollständig erstellt",
		"Standardtexte können der Rechnung hinzugefügt werden",
		"Rechnungsposten werden nun auf der Auftragsseite so dargestellt wie auf der Rechnung",
		"Erweiterete Zeiterfassung wurde hinzugefügt",
		"Zeit wird in Stunden auf der Rechnung dargestellt",
		"Mengeneinheiten können direkt ausgewählt werden",
		"Diverse Fehlerbehebungen in Bezug auf Rechnungstellung und Posten",
	],
	"1.1.13" => [
		"Posten können nun in einem neuen Menü hinzugefügt werden",
		"Es können Posten mit Dateien verknüpft werden",
		"Hamburger Menü wurde hinzugefügt, aktuell noch ohne Inhalt",
		"Auftragsbezeichnung kann geändert werden",
		"Diagrammfarben werden nun zufällig generiert",
		"Bei langen Tabellen bleibt der Tabellenkopf beim Scrollen stehen",
		"Upload für Bilder bei Fahrzeugen funktioniert wieder",
		"Farben sind nun universell und das Menü funktioniert",
		"Überarbeitete Kundenadressen",
		"Ansprechpartner können nun gelöscht und bearbeitet werden",
	],
	"1.1.12" => [
		"Frontoffice wurde hinzugefügt",
		"Website nun mit Shopfunktion",
		"Anzeige eines Default-Images für Produkte",
		"Verbesserungen für Produkte",
		"Cache wurde implementiert, aktuell deaktiviert",
	],
	"1.1.11" => [
		"Verschiedene Fehlerbehebungen",
		"Leistungen wurde verbessert",
		"Vor dem Löschen wird nach einer Bestätigung gefragt",
		"Listen können nun mit Daten gefüllt werden",
		"Datum für Auftragsstellung und Termin kann nun bearbeitet werden",
		"Inputs für Postendaten werden nach dem Hinzufügen geleert",
		"Aufkleber Posten funktioniert jetzt richtig - Seite muss nicht mehr neu geladen werden",
		"Reihenfolge für Postendaten angepasst",
		["Posten können bearbeitet werden", [
			"alte Postendaten werde noch nicht gespeichert",
			"kein Postenverlauf",
			"alle Daten einer Zeile müssen neu eingegeben werden",
		]],
	],
	"1.1.10" => [
		"Aufträge können durchsucht werden",
		"Ansprechpartner wird nun beim Auftrag angezeigt und kann zukünftig geändert werden",
		"Neben dem Gesamtpreis wird nun der geschätzte Gewinn angezeigt",
		"Rabatte für Posten implementiert",
		"Mengeneinheiten hinzugefügt",
		"Bei der Priorität wird nun ein Text statt einer Zahl angezeigt",
		"Auftragstyp muss nun festgelegt werden. Auftragstypen können in den Einstellungen angezeigt werden",
		"Infobuttons laden nun Text aus der Datenbank",
	],
	"1.1.9" => [
		"Erste Überarbeitung des NotificationManagers - Benachrichtigungen werden nun auch wieder entfernt",
		"Auftragsbeschreibung kann nun ordentlich geändert werden",
		"Einführung von Info-Buttons",
		"Notizen können einem Auftrag hinzugefügt werden",
		"Weiterleitung zu neuem Kunden nun richtig",
		"Fehlerbehebungen",
	],
	"1.1.8" => [
		"Designfehler für Auftragskarten behoben",
		"Upload für mehrere Dateien funktioniert jetzt fehlerfrei - mit bebilderter Vorschau",
		"Farbeinstellungen wurden hinzugefügt",
		"Tabellenkopf wird bei Ansprechpartnern angezeigt - also Einfügen nun immer möglich",
	],
	"1.1.7" => [
		"Fahrzeuge werden nun über ein eigenes Menü hinzugefügt",
		"Ansprechpartner können nun über den neuen Tabellengenerator hinzugefügt werden",
		"Auf der Kundenseite werden die Aufträge nun als Karteikarten angezeigt",
		"Bearbeitungsschritte auf der Frontpage können angeklickt werden - man wird zum Auftrag weitergeleitet",
	],
];

/* Versionen für die Navigation nach Hauptversion gruppieren (1.3, 1.2, 1.1) */
$groups = [];
foreach (array_keys($changelog) as $version) {
	$version = (string) $version;
	$groups[implode(".", array_slice(explode(".", $version), 0, 2))][] = $version;
}

$currentVersion = getCurrentVersion();

/** @param array<int, string|array{0: string, 1: array<int, string>}> $items */
$renderItems = function (array $items): string {
	$html = "";
	foreach ($items as $item) {
		if (is_array($item)) {
			$children = "";
			foreach ($item[1] as $child) {
				$children .= "<li>{$child}</li>";
			}
			$html .= "<li>{$item[0]}<ul>{$children}</ul></li>";
		} else {
			$html .= "<li>{$item}</li>";
		}
	}
	return $html;
};

?>
<div class="changelog mx-2.5 lg:grid lg:grid-cols-[12rem_minmax(0,52rem)] lg:gap-2.5 lg:items-start">
	<nav class="defCont mx-0! lg:sticky lg:top-2.5" aria-label="Versionen">
		<span class="group-label mb-2">Versionen</span>
		<div class="flex flex-wrap gap-x-6 gap-y-3 lg:flex-col">
			<?php foreach ($groups as $group => $versions): ?>
				<div>
					<span class="block text-xs font-semibold text-text-muted mb-0.5"><?= $group ?></span>
					<ul class="flex flex-wrap gap-x-2.5 gap-y-0.5 text-sm tabular-nums">
						<?php foreach ($versions as $version): ?>
							<li class="m-0!"><a class="link-primary" href="#<?= $version ?>"><?= $version ?></a></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endforeach; ?>
		</div>
	</nav>

	<div>
		<?php foreach ($changelog as $version => $items): ?>
			<section class="defCont mx-0! scroll-mt-20" id="<?= $version ?>">
				<div class="section-head">
					<h2 class="section-title">Version <?= $version ?></h2>
					<?php if ((string) $version === $currentVersion): ?>
						<span class="stamp stamp-ok">Aktuell</span>
					<?php endif; ?>
				</div>
				<ul class="change-list"><?= $renderItems($items) ?></ul>
			</section>
		<?php endforeach; ?>
	</div>
</div>
