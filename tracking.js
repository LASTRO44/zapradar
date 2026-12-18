(function (window, document) {
    'use strict';

    var STORAGE_KEY = 'zapradar_attribution_v1';
    var PRIVATE_PARAMS = { phone: true, _: true };
    var ATTRIBUTION_KEYS = {
        fbclid: true,
        gclid: true,
        gbraid: true,
        wbraid: true,
        ttclid: true,
        tbclid: true,
        src: true,
        sck: true,
        xcod: true,
        campaign_id: true,
        adset_id: true,
        ad_id: true,
        placement: true,
        site_source_name: true
    };

    function canUseSessionStorage() {
        try {
            var probe = STORAGE_KEY + '_probe';
            window.sessionStorage.setItem(probe, '1');
            window.sessionStorage.removeItem(probe);
            return true;
        } catch (error) {
            return false;
        }
    }

    var hasSessionStorage = canUseSessionStorage();

    function isPrivateParam(key) {
        return !!PRIVATE_PARAMS[String(key).toLowerCase()];
    }

    function isAttributionParam(key) {
        var normalized = String(key).toLowerCase();
        return normalized.indexOf('utm_') === 0 ||
            normalized.indexOf('subid') === 0 ||
            normalized.indexOf('aff_sub') === 0 ||
            !!ATTRIBUTION_KEYS[normalized];
    }

    function paramsToObject(params, attributionOnly) {
        var result = {};
        params.forEach(function (value, key) {
            if (isPrivateParam(key)) return;
            if (attributionOnly && !isAttributionParam(key)) return;
            result[key] = value;
        });
        return result;
    }

    function loadStored() {
        if (!hasSessionStorage) return {};
        try {
            var value = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) || '{}');
            return value && typeof value === 'object' ? value : {};
        } catch (error) {
            return {};
        }
    }

    function saveStored(value) {
        if (!hasSessionStorage) return;
        try {
            window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(value));
        } catch (error) {}
    }

    function capture() {
        var incoming = paramsToObject(new URLSearchParams(window.location.search), true);
        var keys = Object.keys(incoming);
        var stored = loadStored();

        if (keys.length) {
            keys.forEach(function (key) {
                stored[key] = incoming[key];
            });
            saveStored(stored);
        }

        return stored;
    }

    function getAttributionParams() {
        var result = new URLSearchParams();
        var stored = loadStored();

        Object.keys(stored).forEach(function (key) {
            if (!isPrivateParam(key) && isAttributionParam(key)) {
                result.set(key, stored[key]);
            }
        });

        var current = new URLSearchParams(window.location.search);
        current.forEach(function (value, key) {
            if (!isPrivateParam(key) && isAttributionParam(key)) {
                result.set(key, value);
            }
        });

        return result;
    }

    function buildUrl(target, extraParams) {
        var url = new URL(target, window.location.href);
        var attribution = getAttributionParams();

        attribution.forEach(function (value, key) {
            if (!url.searchParams.has(key)) url.searchParams.set(key, value);
        });

        if (extraParams) {
            Object.keys(extraParams).forEach(function (key) {
                var value = extraParams[key];
                if (value !== null && typeof value !== 'undefined' && value !== '') {
                    url.searchParams.set(key, String(value));
                }
            });
        }

        if (/^https?:/i.test(target)) return url.toString();
        return url.pathname.split('/').pop() + url.search + url.hash;
    }

    function navigate(target, extraParams, replace) {
        var url = buildUrl(target, extraParams);
        if (replace) window.location.replace(url);
        else window.location.href = url;
    }

    function readCookie(name) {
        var match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    function ensureFbc() {
        var current = readCookie('_fbc');
        if (current) return current;

        var fbclid = getAttributionParams().get('fbclid');
        if (!fbclid) return null;

        var fbc = 'fb.1.' + Date.now() + '.' + fbclid;
        document.cookie = '_fbc=' + encodeURIComponent(fbc) + '; path=/; max-age=7776000; SameSite=Lax';
        return fbc;
    }

    capture();
    ensureFbc();

    window.ZapTracking = {
        buildUrl: buildUrl,
        navigate: navigate,
        getAttributionParams: getAttributionParams,
        get: function (key) {
            return getAttributionParams().get(key);
        },
        getFbc: ensureFbc,
        readCookie: readCookie
    };
})(window, document);
