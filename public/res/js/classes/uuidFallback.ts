/* crypto.randomUUID gibt es nur über HTTPS (oder localhost). js-classes erzeugt damit die IDs der
 * Statusmeldungen – ohne Ersatz erscheint auf einer per HTTP erreichten Installation keine einzige. */
if (!crypto.randomUUID) {
    crypto.randomUUID = () => "10000000-1000-4000-8000-100000000000".replace(/[018]/g, c =>
        (+c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (+c / 4)))).toString(16)
    ) as ReturnType<Crypto["randomUUID"]>;
}
