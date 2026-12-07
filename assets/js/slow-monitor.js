/**
 * Lightweight client-side performance monitor.
 *
 * It measures how long the browser actually waits (TTFB, DOMContentLoaded,
 * window.load) and how many long main-thread tasks freeze the UI, then reports
 * only genuinely slow page loads to /diagnostics/client-slow.
 *
 * Reports are fire-and-forget (navigator.sendBeacon) so they never block the
 * page or delay navigation.
 */
(function () {
    'use strict';

    var endpoint = window.HRMS_SLOW_LOG_URL;
    if (!endpoint || !navigator.sendBeacon || !window.performance) {
        return;
    }

    var longTasks = [];
    var reported = false;
    var loaded = false;

    try {
        if (typeof PerformanceObserver !== 'undefined') {
            var observer = new PerformanceObserver(function (list) {
                list.getEntries().forEach(function (entry) {
                    if (entry.duration >= 200) {
                        longTasks.push({
                            start: Math.round(entry.startTime),
                            dur: Math.round(entry.duration)
                        });
                        if (longTasks.length > 20) {
                            longTasks.shift();
                        }
                    }
                });
            });
            observer.observe({ entryTypes: ['longtask'] });
        }
    } catch (e) {
        // Long task observer is not available in this browser.
    }

    function navTiming() {
        var nav = (performance.getEntriesByType && performance.getEntriesByType('navigation')[0]) || {};
        return {
            ttfb: Math.round(nav.responseStart || 0),
            dcl: Math.round(nav.domContentLoadedEventEnd || 0),
            load: Math.round(nav.loadEventEnd || 0)
        };
    }

    function longTaskTotal() {
        var total = 0;
        longTasks.forEach(function (task) {
            total += task.dur;
        });
        return total;
    }

    function report(hung) {
        if (reported) {
            return;
        }

        var timing = navTiming();
        var total = longTaskTotal();
        var isSlow = hung || timing.load >= 3000 || timing.dcl >= 3000 || timing.ttfb >= 1500 || total >= 500;

        if (!isSlow) {
            reported = true;
            return;
        }

        reported = true;

        var payload = {
            url: location.href,
            ttfb: timing.ttfb,
            dcl: timing.dcl,
            load: timing.load,
            longTasks: longTasks,
            longTaskTotal: total,
            hung: !!hung,
            ts: new Date().toISOString()
        };

        try {
            navigator.sendBeacon(
                endpoint,
                new Blob([JSON.stringify(payload)], { type: 'application/json' })
            );
        } catch (e) {
            try {
                navigator.sendBeacon(endpoint, JSON.stringify(payload));
            } catch (e2) {
                // Nothing else we can do; never block the user.
            }
        }
    }

    window.addEventListener('load', function () {
        loaded = true;
        // Let the browser settle so long tasks after load are captured too.
        setTimeout(function () {
            report(false);
        }, 3000);
    });

    // A hung external resource prevents window.load from ever firing. Report it
    // while the page is still stuck so we can identify what is blocking.
    setTimeout(function () {
        if (!loaded) {
            report(true);
        }
    }, 12000);

    window.addEventListener('beforeunload', function () {
        if (!reported) {
            report(!loaded);
        }
    });
})();
