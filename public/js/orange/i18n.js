/**
 * The player's language for Orange's page modules: the words the page was given by
 * resources/views/play/i18n.blade.php (window.ORANGE_I18N). English is the key itself, so a
 * page without them (English, or a test) shows the English text.
 *
 *   __('Free spins left: :count', { count: 5 })
 *
 * :name is replaced by vars.name, longest names first (as Laravel's __() does).
 */
function data() {
    const d = globalThis.ORANGE_I18N;
    return d && typeof d === 'object' && d.strings ? d : { locale: 'en', strings: {} };
}

/** The page's language code: "en", "tr", … */
export function locale() {
    return data().locale || 'en';
}

/** The player's words for an English text, with :name placeholders filled from vars. */
export function __(text, vars) {
    const strings = data().strings;
    const s = Object.prototype.hasOwnProperty.call(strings, text) ? strings[text] : text;
    if (!vars) {
        return s;
    }
    const names = Object.keys(vars).sort((a, b) => b.length - a.length);
    if (!names.length) {
        return s;
    }
    const pattern = new RegExp(`:(${names.map((n) => n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})`, 'g');
    return String(s).replace(pattern, (_, name) => String(vars[name]));
}

/** Text in capitals the way the player's language writes them (Turkish i → İ, ı → I). */
export function upper(text) {
    return String(text).toLocaleUpperCase(locale());
}
