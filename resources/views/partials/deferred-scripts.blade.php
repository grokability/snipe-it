{{-- Keep legacy page scripts in global scope, but wait for the application's
     module scripts before running them. The template can also contain modals
     and other markup; restore all of it before activating any scripts. --}}
<script nonce="{{ csrf_token() }}">
    (function () {
        async function activatePageScripts() {
            var template = document.getElementById('deferred-page-scripts');
            if (!template) {
                return;
            }

            var content = template.content;
            var scripts = [];

            content.querySelectorAll('script').forEach(function (original) {
                var type = (original.getAttribute('type') || '').trim().toLowerCase();
                // JSON and HTML templates are data, not executable scripts.
                if (type && type !== 'module' && !/^(text|application)\/(x-)?(java|ecma)script$/.test(type)) {
                    return;
                }

                var placeholder = document.createComment('deferred page script');
                original.replaceWith(placeholder);
                scripts.push({ original: original, placeholder: placeholder });
            });

            template.replaceWith(content);

            for (var entry of scripts) {
                var original = entry.original;
                var script = document.createElement('script');
                // Dynamically inserted external scripts otherwise default to async.
                script.async = false;
                for (var attribute of original.attributes) {
                    script.setAttribute(attribute.name, attribute.value);
                }
                // Browsers hide nonce attribute values; use the nonce property.
                script.nonce = original.nonce;
                script.textContent = original.textContent;

                var skipped = script.noModule && 'noModule' in HTMLScriptElement.prototype;
                // Inline modules execute asynchronously and do not emit load.
                var waitsForLoad = !skipped && script.hasAttribute('src');
                var loaded;
                if (waitsForLoad) {
                    loaded = new Promise(function (resolve) {
                        script.addEventListener('load', resolve, { once: true });
                        script.addEventListener('error', function () {
                            // As with parser-inserted scripts, a failed download
                            // should report an error without skipping later scripts.
                            console.error('Failed to load page script:', script.src);
                            resolve();
                        }, { once: true });
                    });
                }

                entry.placeholder.replaceWith(script);
                if (waitsForLoad) {
                    await loaded;
                }
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', activatePageScripts, { once: true });
        } else {
            activatePageScripts();
        }
    })();
</script>
