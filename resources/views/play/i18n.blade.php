{{--
    The player's language for a page's scripts: window.ORANGE_I18N = { locale, strings } and a
    global __(text, vars), the same as Blade's __(): the English text is the key, and :name in
    it is replaced by vars.name (longest names first, as Laravel does). Missing words stay in
    English. Modules import the same from public/js/orange/i18n.js.

    @include('play.i18n', ['areas' => ['lobby']]) — 'common' is always included.
--}}
@php
    $i18nLocale = \App\Support\PlayerLanguage::current();
    $i18nAreas = array_values(array_unique(array_merge(['common'], $areas ?? [])));
    $i18nData = [
        'locale' => $i18nLocale,
        'strings' => (object) ($i18nLocale === 'en' ? [] : \App\Support\PlayerLanguage::strings($i18nLocale, $i18nAreas)),
    ];
@endphp
<script>
    window.ORANGE_I18N = {!! json_encode($i18nData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};
    window.__ = function (text, vars) {
        var s = Object.prototype.hasOwnProperty.call(window.ORANGE_I18N.strings, text) ? window.ORANGE_I18N.strings[text] : text;
        if (!vars) {
            return s;
        }
        var names = Object.keys(vars).sort(function (a, b) { return b.length - a.length; });
        if (!names.length) {
            return s;
        }
        var pattern = new RegExp(':(' + names.map(function (n) { return n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|') + ')', 'g');
        return String(s).replace(pattern, function (_, name) { return String(vars[name]); });
    };
</script>
