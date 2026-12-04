(function () {
    'use strict';

    var root = document.body.getAttribute('data-root') || '';
    var themeToggle = document.querySelector('[data-theme-toggle]');
    var navToggle = document.querySelector('[data-nav-toggle]');
    var scrim = document.querySelector('[data-nav-scrim]');
    var dialog = document.getElementById('search-dialog');
    var input = document.getElementById('search-input');
    var results = document.getElementById('search-results');
    var searchIndex = null;
    var activeIndex = -1;
    var currentResults = [];

    function setTheme(theme) {
        document.documentElement.dataset.theme = theme;
        try {
            localStorage.setItem('bf-theme', theme);
        } catch (error) {
            /* private mode */
        }
        if (themeToggle) {
            themeToggle.setAttribute('aria-label', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
        }
    }

    if (themeToggle) {
        themeToggle.addEventListener('click', function () {
            setTheme(document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark');
        });
    }

    try {
        var requestedTheme = new URLSearchParams(window.location.search).get('theme');
        if (requestedTheme === 'light' || requestedTheme === 'dark') {
            setTheme(requestedTheme);
        }
    } catch (error) {
        /* no URLSearchParams */
    }

    function setNav(open) {
        document.body.classList.toggle('nav-open', open);
        if (navToggle) {
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            navToggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
        }
    }

    if (navToggle) {
        navToggle.addEventListener('click', function () {
            setNav(!document.body.classList.contains('nav-open'));
        });
    }

    if (scrim) {
        scrim.addEventListener('click', function () {
            setNav(false);
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && document.body.classList.contains('nav-open')) {
            setNav(false);
        }
    });

    // Copy buttons on code blocks.
    document.querySelectorAll('.prose pre, .showcase-code pre, .snippet-card pre, .window pre').forEach(function (pre) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'copy-button';
        button.innerHTML = '<svg class="icon" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5.5" y="5.5" width="7" height="8" rx="1"></rect><path d="M3.5 10.5v-7a1 1 0 0 1 1-1h6"></path></svg><span>Copy</span>';
        button.setAttribute('aria-label', 'Copy code');
        pre.appendChild(button);
        button.addEventListener('click', function () {
            var text = pre.querySelector('code') ? pre.querySelector('code').innerText : pre.innerText;
            var done = function () {
                button.querySelector('span').textContent = 'Copied';
                window.setTimeout(function () {
                    button.querySelector('span').textContent = 'Copy';
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, function () {});
            } else {
                var area = document.createElement('textarea');
                area.value = text;
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                try { document.execCommand('copy'); done(); } catch (error) {}
                document.body.removeChild(area);
            }
        });
    });

    // Active "On this page" links.
    var tocLinks = Array.prototype.slice.call(document.querySelectorAll('.docs-toc a[href^="#"]'));
    if (tocLinks.length && 'IntersectionObserver' in window) {
        var linksByID = {};
        tocLinks.forEach(function (link) {
            linksByID[link.getAttribute('href').slice(1)] = link;
        });
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) { return; }
                tocLinks.forEach(function (link) { link.classList.remove('active'); });
                var link = linksByID[entry.target.id];
                if (link) { link.classList.add('active'); }
            });
        }, { rootMargin: '-80px 0px -70% 0px', threshold: 0 });
        document.querySelectorAll('.prose h2[id], .prose h3[id]').forEach(function (heading) {
            observer.observe(heading);
        });
    }

    // Search.
    function escapeHtml(value) {
        return value.replace(/[&<>"]/g, function (character) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[character];
        });
    }

    function highlight(text, terms) {
        var safe = escapeHtml(text);
        terms.forEach(function (term) {
            if (term.length < 2) { return; }
            var pattern = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            safe = safe.replace(new RegExp('(' + pattern + ')', 'ig'), '<em>$1</em>');
        });
        return safe;
    }

    function openSearch() {
        if (!dialog) { return; }
        if (!dialog.open) { dialog.showModal(); }
        if (input) {
            input.value = '';
            input.focus();
        }
        activeIndex = -1;
        renderSearch('');
        if (searchIndex === null) {
            fetch(root + 'assets/search.json')
                .then(function (response) { return response.ok ? response.json() : []; })
                .then(function (data) {
                    searchIndex = Array.isArray(data) ? data : [];
                    renderSearch(input ? input.value : '');
                })
                .catch(function () { searchIndex = []; });
        }
    }

    function closeSearch() {
        if (dialog && dialog.open) { dialog.close(); }
    }

    function renderSearch(query) {
        if (!results) { return; }
        var terms = query.toLowerCase().split(/\s+/).filter(Boolean);
        currentResults = [];
        activeIndex = -1;

        if (!terms.length) {
            results.innerHTML = '<p class="search-hint">Search every guide. Press <kbd>↑</kbd> <kbd>↓</kbd> to move, <kbd>Enter</kbd> to open.</p>';
            return;
        }

        var entries = searchIndex || [];
        currentResults = entries
            .map(function (entry) {
                var haystack = (entry.title + ' ' + entry.section + ' ' + entry.text).toLowerCase();
                var score = 0;
                var missing = false;
                terms.forEach(function (term) {
                    var at = haystack.indexOf(term);
                    if (at === -1) { missing = true; return; }
                    score += (entry.title.toLowerCase().indexOf(term) !== -1) ? 12 : 0;
                    score += (entry.section.toLowerCase().indexOf(term) !== -1) ? 8 : 0;
                    score += Math.max(0, 6 - at / 80);
                });
                return missing ? null : { entry: entry, score: score };
            })
            .filter(Boolean)
            .sort(function (a, b) { return b.score - a.score; })
            .slice(0, 12)
            .map(function (item) { return item.entry; });

        if (!currentResults.length) {
            results.innerHTML = '<p class="search-empty">No results. The tape is silent.</p>';
            return;
        }

        results.innerHTML = currentResults.map(function (entry, index) {
            var snippet = entry.text ? entry.text.slice(0, 120) : entry.description || '';
            return '<a class="search-result' + (index === 0 ? ' active' : '') + '" data-index="' + index + '" href="' + entry.page + '.html#' + entry.anchor + '">'
                + '<strong>' + highlight(entry.title + ' · ' + entry.section, terms) + '</strong>'
                + '<span>' + highlight(snippet, terms) + '</span></a>';
        }).join('');
        activeIndex = 0;

        Array.prototype.forEach.call(results.querySelectorAll('.search-result'), function (link) {
            link.addEventListener('mouseenter', function () {
                setActive(parseInt(link.getAttribute('data-index'), 10));
            });
        });
    }

    function setActive(index) {
        if (!currentResults.length) { return; }
        activeIndex = (index + currentResults.length) % currentResults.length;
        Array.prototype.forEach.call(results.querySelectorAll('.search-result'), function (link, position) {
            link.classList.toggle('active', position === activeIndex);
        });
    }

    if (input) {
        input.addEventListener('input', function () {
            renderSearch(input.value);
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActive(activeIndex + 1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActive(activeIndex - 1);
            } else if (event.key === 'Enter') {
                var active = results ? results.querySelector('.search-result.active') : null;
                if (active) {
                    event.preventDefault();
                    window.location.href = active.getAttribute('href');
                }
            }
        });
    }

    if (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) { closeSearch(); }
        });
    }

    document.addEventListener('keydown', function (event) {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            openSearch();
        }
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-search-open]'), function (button) {
        button.addEventListener('click', openSearch);
    });
})();
