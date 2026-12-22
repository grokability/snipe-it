{{-- Per-user show/hide toggles that persist to localStorage. Each toggle
     drives the visibility of every element on the page that carries
     data-hideable="<toggle name>". Callers pass only the toggles that
     apply to the view they are rendering on (e.g. maintenances has no
     cost well, so it omits "cost"). --}}
@props([
    'toggles' => ['timeline', 'null-fields', 'cost'],
])

@php
    $labels = [
        'timeline' => trans('general.show_recent_activity'),
        'null-fields' => trans('general.show_empty_fields'),
        'cost' => trans('general.show_cost_fields'),
    ];
@endphp

<div class="hidden-print" style="clear: both; height: 60px;" aria-hidden="true"></div>
<div class="snipe-box-footer-visibility-toggles box-footer hidden-print"
     style="margin: 0 -10px -10px; padding: 10px; display: flex; flex-wrap: wrap; gap: 15px; font-size: 12px; color: var(--text-help);">
    @foreach ($toggles as $toggle)
        @if (isset($labels[$toggle]))
            <label style="display: inline-flex; align-items: center; gap: 6px; font-weight: normal; margin: 0; cursor: pointer; white-space: nowrap; color: inherit;">
                <input type="checkbox"
                       data-snipe-visibility-toggle="{{ $toggle }}"
                       checked
                       style="margin: 0;">
                <span>{{ $labels[$toggle] }}</span>
            </label>
        @endif
    @endforeach
</div>

@once
    <style>
        [data-hideable] { transition: opacity 0.25s ease; }
        .snipe-fading-out { opacity: 0 !important; }
        .snipe-hidden-by-pref { display: none !important; }
    </style>
    <script>
        (function () {
            const KEY_PREFIX = 'snipe-visibility-';
            const FADE_MS = 250;

            // ~= matches space-separated token lists so a single element
            // can belong to multiple hide groups (e.g. data-hideable="cost null-fields").
            function elementsFor(target) {
                return document.querySelectorAll('[data-hideable~="' + target + '"]');
            }

            // Instant apply, used on page load so hidden elements don't
            // briefly flash in before the toggle state is applied.
            function applyPrefInstant(target, visible) {
                elementsFor(target).forEach(function (el) {
                    el.classList.toggle('snipe-fading-out', !visible);
                    el.classList.toggle('snipe-hidden-by-pref', !visible);
                });
            }

            // Animated apply, used on user click. Fades opacity, then
            // collapses from layout after the transition completes.
            function applyPrefAnimated(target, visible) {
                elementsFor(target).forEach(function (el) {
                    if (visible) {
                        el.classList.remove('snipe-hidden-by-pref');
                        requestAnimationFrame(function () {
                            el.classList.remove('snipe-fading-out');
                        });
                    } else {
                        el.classList.add('snipe-fading-out');
                        setTimeout(function () {
                            // Only collapse if the toggle is still off.
                            // Rapid clicks can race, so re-check the class.
                            if (el.classList.contains('snipe-fading-out')) {
                                el.classList.add('snipe-hidden-by-pref');
                            }
                        }, FADE_MS);
                    }
                });
            }

            function initToggle(toggle) {
                const target = toggle.dataset.snipeVisibilityToggle;
                const stored = localStorage.getItem(KEY_PREFIX + target);
                const visible = stored === null ? true : stored === 'true';
                toggle.checked = visible;
                applyPrefInstant(target, visible);
                toggle.addEventListener('change', function () {
                    localStorage.setItem(KEY_PREFIX + target, toggle.checked);
                    applyPrefAnimated(target, toggle.checked);
                });
            }

            document.querySelectorAll('[data-snipe-visibility-toggle]').forEach(initToggle);
        })();
    </script>
@endonce
