# Beschreibung des SDKs zur Übertragung von Rechtstexten

**Hinweis:** *Dieses Dokument beschreibt das PHP SDK. Für eine Beschreibung des XML Austauschformates lesen Sie
bitte das Dokument [LTI XML Spezifikation](LTI_XML_Specification_de.md).*

Die IT-Recht Kanzlei nutzt XML Dateien, um Rechtstexte an die Systeme ihrer Mandanten zu übertragen.

**Wichtig:** Die Texte werden ausschließlich per Push-Mechanismus an die Zielsysteme übertragen.
Dafür muss Ihr System einen API-Endpunkt zur Verfügung stellen, der öffentlich erreichbar ist.

Die Daten werden per POST im XML-Format an Ihre Schnittstelle übertragen. Das XML-Dokument ist UTF-8 kodiert.
Aktuell kann das XML-Dokument als `Content-Type: text/xml` übertragen werden (bevorzugt) oder alternativ als
`application/x-www-form-urlencoded` mit dem POST-Parameter `xml` (`$_POST['xml']`).

Andere Vereinbarungen sind möglich.

## Implementierung und Verwendung des PHP-SDKs

Für die Nutzer unserer IT-Recht Kanzlei Schnittstelle mit PHP Backend bieten wir ein SDK an. Das SDK ist
übersichtlich gestaltet und leicht zu verwenden. Zunächst müssen die zwei abstrakten Methoden der Klasse `LTIHandler`
und eine der beiden Authentifizierungsmethoden überschrieben werden.

### Erstellung eines eigenen LTIHandlers

#### preHandleRequest()

Diese Methode kann verwendet werden, um Ressourcen zu initialisieren oder
um Vorbedingungen zu validieren (z.B. Konfigurationseinstellungen), die das
Zielsystem erfüllen muss, um zu funktionieren.

Wenn die erforderlichen Bedingungen nicht erfüllt sind, können Sie hier eine
Exception vom Typ `LTIError` auslösen, die in eine korrekt formatierte Fehlerantwort
umgewandelt wird.

#### Authentifizierungsmethoden

Damit Sie sicherstellen können, dass die Übertragung der Rechtstexte von System der IT-Recht Kanzlei stammen,
können Sie eine der beiden folgenden Methoden implementieren.

##### isTokenValid(string $token): bool

Hier muss die Korrektheit des übermittelten Tokens geprüft werden, wenn das
System mit einem Token arbeiten soll.

Der Token sollte von Ihrem System automatisiert  generiert werden. Um ein zufälliges
Token zu erzeugen können Sie die Methode `LTI::generateToken()` verwenden.
Der Token sollte dem Nutzer Ihrer Schnittstelle angezeigt werden, damit der Nutzer
den Token im Mandantenportal der IT-Recht Kanzlei hinterlegen kann.

Vergleichen Sie den übermittelten Token mit `hash_equals()` statt mit `==` oder `===`,
damit der Vergleich nicht über die Antwortzeit ausgewertet werden kann.

Dies ist die bevorzugte Authentifizierungsmethode.

##### validateUserPass(string $username, string $password): bool

Hier muss die Korrektheit von einem übermittelten Benutzernamen und Passwort
geprüft werden. Den Benutzernamen und das Passwort können die Benutzer in Ihrem
Plugin selbst vergeben oder es kann von Ihrem Plugin erstellt werden.
Benutzername und Passwort müssen anschließend bei der Einrichtung der Schnittstelle
im Mandantenportal hinterlegt werden.

Bitte teilen Sie dem technischen Support der IT-Recht Kanzlei vorab mit,
ob das Passwort im Klartext oder gehasht (inkl. Algorithmus) übertragen werden soll.

#### handleActionGetAccountList(): LTIAccountListResult

Diese Funktion soll als Ergebnis eine Liste aller Verkaufskanäle (Sales Channels)
Ihres Systems zurückliefern. Für jeden Verkaufskanal ist eine ID (`accountid`)
und der Name (`accountname`) anzugeben. Zusätzlich kann zu jedem Verkaufskanal
eine Liste der verfügbaren Zielsprachen und -länder übergeben werden.

Auch wenn es sich bei Ihrem System nicht um ein Multishop-System handelt, wird
empfohlen diese Funktion zu implementieren, um die unterstützten Zielsprachen
und -länder Ihres Systems bekannt zu machen. Für diesen Anwendungsfall muss nur
ein Verkaufskanal angegeben werden, bei dem die ID mit `0` angeben wird. Der
Accountname kann ebenfalls leer bleiben.

#### handleActionPush(LTIPushData $data): LTIPushResult

Nachdem der Request am Plugin angekommen ist, muss das Dokument in die
entsprechende Zielseite integriert werden. Die Verarbeitung des Dokuments wird
hier vorgenommen. Das Objekt `LTIPushData` verfügt über Getter-Methoden für alle
Eigenschaften des Dokuments, die abgefragt und anschließend weiterverarbeitet
werden können.

Bitte orientieren Sie sich an den in der Klasse `LTIPushData` hinterlegten Doc-Comments
für weitere Informationen.

Sollte Ihr System den Rechtstext nicht verarbeiten können, zum Beispiel weil das Dokument
in einer Sprache verfasst ist, die Ihr System nicht unterstützt, werfen Sie bitte
eine Exception vom Typ `LTIError` mit dem entsprechenden Fehlercode und einer
Fehlernachricht, die es dem Nutzer Ihrer Schnittstelle ermöglicht den Fehler
selbst zu beheben. Für weitere Details lesen Sie bitte den Abschnitt "Fehler-Codes".

##### Prüfung der übertragenen Daten

Bevor Ihre `handleActionPush()` Implementation aufgerufen wird, prüft das SDK die übertragenen Daten.
Entspricht ein Element nicht den folgenden Vorgaben, wird der Push mit dem
angegebenen Fehlercode abgelehnt und Ihre Implementation nicht aufgerufen.

* `rechtstext_type` (Fehlercode 4): `impressum`, `agb`, `datenschutz` oder `widerruf`
* `rechtstext_title` (Fehlercode 18): Reiner Text in einer Zeile, keine HTML-Tags
* `rechtstext_language` (Fehlercode 9): ISO 639-1, zwei Kleinbuchstaben
* `rechtstext_language_iso639_2b` (Fehlercode 9): ISO 639-2/B, drei Kleinbuchstaben
* `rechtstext_country` (Fehlercode 17): ISO 3166-1 alpha-2, zwei Großbuchstaben
* `rechtstext_text` (Fehlercode 5): Reiner Text, keine HTML-Tags
* `rechtstext_html` (Fehlercode 6): Nur einfaches HTML, siehe `LTIHtmlValidator`
* `rechtstext_pdf` (Fehlercode 7): Base64-kodiertes PDF Dokument (optional, siehe unten)
* `rechtstext_pdf_url` (Fehlercode 7): URL, von der das PDF Dokument heruntergeladen werden kann
* `rechtstext_pdf_md5hash` (Fehlercode 7): MD5-Prüfsumme für das PDF Dokument
* `rechtstext_pdf_filenamebase_suggestion` (Fehlercode 19): Vorgeschlagener Dateiname für das PDF ohne Dateiendung, nur Buchstaben, Ziffern, Leerzeichen, `-` und `_`
* `rechtstext_pdf_localized_filenamebase_suggestion` (Fehlercode 8): Vorgeschlagener Dateiname für das PDF in Landessprache ohne Dateiendung, nur Buchstaben, Ziffern, Leerzeichen, `-` und `_`

Das HTML in `rechtstext_html` wird darauf geprüft, dass es nur einfache Formatierungen
enthält. Enthält es andere Elemente, Attribute oder Inhalte, wird der Push abgelehnt.
Details finden Sie in der Klasse `LTIHtmlValidator` und in der
[LTI XML Spezifikation](LTI_XML_Specification_de.md). Mit `LTIHtmlValidator::validate()` können
Sie auch selbst HTML prüfen, z. B. Rechtstexte, die von einer älteren Version Ihres Plugins
gespeichert wurden. Bei unzulässigem HTML wirft die Methode eine `\InvalidArgumentException`.

Überträgt die IT-Recht Kanzlei eine PDF-Version des Rechtstextes, sind alle `rechtstext_pdf_*`
Elemente immer enthalten. Fehlt eines davon, wird der Push abgelehnt. Optional ist nur
`rechtstext_pdf`: Die IT-Recht Kanzlei kann das Element weglassen, falls das XML-Dokument sonst
so groß würde, dass Ihr Server es wegen der maximalen POST-Größe ablehnt. `getPdf()` lädt das PDF
in diesem Fall automatisch über `rechtstext_pdf_url` herunter.
Für den Rechtstexttyp `impressum` wird aktuell kein PDF übertragen.

Die vorgeschlagenen Dateinamen enthalten keine Dateiendung. Bitte ergänzen Sie `.pdf` selbst,
bevor Sie die Datei speichern.

Beim Herunterladen der PDF-Datei über `rechtstext_pdf_url` prüft `getPdf()` die
MD5-Prüfsumme. Die Datei darf höchstens 20 MB groß sein.

Die PDF-Datei wird nur per HTTPS mit gültigem Zertifikat von den Servern der IT-Recht Kanzlei heruntergeladen (`it-recht-kanzlei.de`
und `itrk.legal` samt Subdomains, siehe `LTIPdfDownloader::ALLOWED_HOSTS`). Andernfalls könnte jemand,
der in den Besitz der Zugangsdaten Ihrer Schnittstelle gelangt, Ihren Server Anfragen an beliebige
Adressen stellen lassen, z. B. in Ihrem internen Netzwerk. Möchten Sie während der Entwicklung PDFs
von einem eigenen Testserver übertragen, können Sie dessen Hostnamen oder IP-Adresse freigeben:

```php
$lti = new \ITRechtKanzlei\LegalText\Sdk\LTI($ltiHandler, '1.2', '1.0');
// Nur während der Entwicklung verwenden!
$lti->addAllowedPdfHost('test.example.com');
$lti->addAllowedPdfHost('127.0.0.1');
```

Für so freigegebene Hosts sind die Sicherheitsprüfungen gelockert: Die PDF-Datei darf auch per HTTP
oder per HTTPS mit ungültigem bzw. selbst signiertem Zertifikat heruntergeladen werden.

**Wichtig:** Verwenden Sie `addAllowedPdfHost()` niemals in einem Produktivsystem, auch nicht
abhängig von einer Einstellung. Jeder, der in den Besitz der Zugangsdaten Ihrer Schnittstelle
gelangt, könnte Ihren Server sonst Anfragen an die freigegebenen Hosts stellen lassen.

Der Wert von `getMultiShopId()` wird nicht geprüft und kann eine beliebige Zeichenkette
sein. Bitte maskieren Sie ihn entsprechend, bevor Sie ihn verwenden, z. B. in
Datenbankabfragen oder Dateipfaden.

In Absprache mit der IT-Recht Kanzlei können beim Push weitere, partnerspezifische Elemente
übertragen werden, die das SDK nicht kennt. Über `LTIPushData::getXml()` haben Sie Zugriff auf
das vollständige XML-Dokument und damit auf diese Elemente. Das SDK prüft sie nicht, bitte
prüfen Sie die Werte daher selbst. Für alle übrigen Elemente verwenden Sie bitte die
jeweiligen Getter-Methoden, sie liefern die geprüften Werte.

### Verwendung der LTI Klasse und des von Ihnen implementierten LTIHandlers.

Die Klasse `LTI` (`LTI.php`) übernimmt die Vorverarbeitung der übermittelten XML-Daten,
wertet die auszuführende Aktion aus und führt einen Großteil der Fehlerbehandlung
durch. Um die Lauffähigkeit des SDKs zu gewährleisten, sollte diese Datei nicht
geändert werden.

Der Konstruktor der LTI-Klasse benötigt drei Parameter.

1. Eine Instanz Ihrer überschriebenen LTIHandler-Klasse
2. Die Version des Systems, das mit ihrer Implementation angesprochen wird
3. Die Version Ihrer Implementation, in dem das SDK verwendet wird

Als letzter Schritt muss die `handleRequest()`-Methode des Objekts der LTI-Klasse aufgerufen
werden. Als Parameter wird das empfangene XML Dokument als String übergeben.

Sowohl Fehlerbehandlung innerhalb des SDKs, als auch das Vorbereiten der Response
für den IT-Recht Kanzlei Server werden vom SDK automatisch behandelt. Der Entwickler kann diese
Aspekte ignorieren.

Eine Beispielimplementierung für die Verwendung des SDKs finden Sie im Verzeichnis
[example-implementation](example-implementation).

## Allgemeines

### Versionierung

Voraussetzungen für die Verarbeitung der Versionsnummern durch das Mandantenportal der
IT-Recht Kanzlei:

* `meta_modulversion`: Vergeben Sie für Ihre Implementation bei Erstersterstellung und bei jedem
  folgenden Update hochzählende Versionsnummern
* `meta_shopversion`: Hier wenn möglich ebenfalls eine durch 
  Vergleichsoperatoren vergleichbare Systemversionsnummer übermitteln (z.B. "2.0" statt
  "XY2" - andernfalls nach Absprache). Teilen Sie uns bitte die Struktur Ihrer
  Versionierung mit (z.B. "major.minor"), damit wir diese intern korrekt verarbeiten können.

### Multishop-Systeme

Falls es sich bei Ihrem System um ein sogenanntes Multishop-System handelt,
d.h. unter eine Administrationsoberfläche existieren mehrere Verkaufskanäle/Dienste,
ist es erforderlich, dass dem Benutzer Ihrer Implementation im Mandantenportal
der IT-Recht Kanzlei zunächst eine Auswahlmöglichkeit angeboten wird, für welchen
Verkaufskanal/Dienst die Rechtstexte übertragen werden sollen.

Die Liste der Verkaufskanäle wird mithilfe der Funktion `handleActionGetAccountList()`
abgerufen.

Bei der anschließenden Übertragung eines Rechtstextes kann für Multishop-Systeme
innerhalb der Methode `handleActionPush()` die vom Benutzer ausgewählte ID des
Verkaufskanals vom `LTIPushData` Objekt mithilfe der Methode `getMultiShopId()`
abgerufen werden.

### Best Practices

* Vergeben Sie für Ihr Modul bei Erstersterstellung und bei jedem folgenden Update
  ordentliche numerische, hochzählende Versionsnummern (z.B. "1.0", "1.1", "1.2", ...).
  Neben klassischen Versionsnummern kann hier auch numerisch das
  Veröffentlichungsdatum genutzt werden (z.B. "20230827", Format YYYYMMDD).
  Nennen Sie die aktuelle Versionsnummer immer in der dem Modul beiliegenden
  Dokumentation / Installationsanleitung und mindestens in der Haupt-Programmdatei.
* Fügen Sie Ihrem Modul-Download oder auf der Download-Seite eine gut verständliche
  Installationsanleitung bei. Berücksichtigen Sie in Ihrer Beschreibung auch
  Sonderfälle (z.B. für ältere Shopversionen).
* Fügen Sie neuen Versionen Ihrer Implementation (Updates) eine Beschreibung für den Nutzer
  bei, wie die Aktualisierung auf die neueste Version durchzuführen ist (diese
  weicht oft von der klassischen Installationsanleitung ab), sofern das Update nicht
  automatisch abläuft (z.B. durch einen Klick auf "Update" im Modul-Store des Shops).
* Fügen Sie neuen Veröffentlichungen Ihrer Implementation (Updates) eine
  changelog.txt o. Ä. bei, um den Nutzer über die Neuerungen und
  Fehlerkorrekturen zu informieren.

### Statuscodes

* **success:** Es hat alles geklappt. Sie bestätigen,
    * dass bei der Abfrage der Version keine Fehler aufgetreten sind
    * dass bei der Abfrage der Accountliste keine Fehler aufgetreten sind
    * dass bei einem Push eines Rechtstextes dieser erfolgreich im Account/Shop des Users publiziert wurde
* **error:** Unabhängig vom Fehlercode wird der Status der Fehler-Response immer "error" sein

### Fehler-Codes

Die Fehler-Codes sind in der Datei LTIError.php dokumentiert. Bitte verwenden Sie,
wenn möglich, nur die in der Datei definierten Fehler-Codes.

Vermeiden Sie die Verwendung des Fehlercodes 99 so gut es geht.

Schlägt die Authentifizierung fehl, enthält die Antwort keine Informationen über
Ihr System (Versionen, `meta_*`-Elemente, Dateipfade, Stacktraces). Von Exceptions,
die nicht vom Typ `LTIError` sind, wird in diesem Fall auch die Fehlernachricht nicht
ausgegeben. Werfen Sie in `preHandleRequest()` daher bitte eine `LTIError` Exception,
wenn die Fehlernachricht für den Nutzer sichtbar sein soll, und achten Sie darauf, dass
sie keine vertraulichen Informationen enthält.

Eigene Fehlercodes können mit dem Zahlenraum >= 100 definiert werden. Bitte teilen
Sie den Fehlercode und dessen Bedeutung der IT-Recht Kanzlei mit. Fehlercodes für
weitere generische Fehler können nach Absprache auch dem Zahlenraum < 100 hinzugefügt werden.

## Testwerkzeuge

Um Ihre Implementierung der Schnittstelle testen zu können, lesen Sie bitte die
[README_de.md](../testSuite/README_de.md) im Verzeichnis [testSuite](../testSuite).

Als weiteres Werkzeug zum Testen können Sie das
[LTI Test Tool](https://www.it-recht-kanzlei.de/developer/sdk.php) verwenden.
Dort können Sie die API-URL und die Daten zur Authentifikation für ihr
Testsystem hinterlegen und Requests mit der Rechtstexteschnittstelle
der IT-Recht Kanzlei ausführen.

## Integration Ihres Systems in das Mandantenportal

Sobald Sie die Anbindung an Ihr System fertiggestellt haben, kontaktieren Sie bitte den technischen Support
der IT-Recht Kanzlei. Folgende Informationen werden benötigt, um Ihr System in das Mandantenportal der Kanzlei
zu integrieren:

* Endpunkt, unter dem Ihre Anbindung erreichbar ist,
* Authentifizierungsmethode (Token oder Username/Password und ggf. Password-Hash-Algorithmus)
* Unterstützt ihr System die PDF-Anhänge

Falls möglich stellen Sie den Technikern der IT-Recht Kanzlei bitte einen Testzugang zu Ihrem System zur Verfügung.
Dies Ermöglicht die Erstellung einer Handlungsanleitung für die zukünftigen Nutzer der Schnittstelle und eine
abschließende Qualitätskontrolle.

## Details der Implementierung innerhalb des SDK

Sollten Sie das SDK nicht verwenden können, finden Sie in dem Dokument
[LTI XML Spezifikation](LTI_XML_Specification_de.md) eine vollständige Beschreibung
der XML Requests und Responses inklusive einiger Beispiele.

Weitere Beispiele sind in den Verzeichnissen [example-xmls](example-xmls)
und [testCases](../testSuite/testCases) enthalten.
