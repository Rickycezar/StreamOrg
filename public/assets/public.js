/* Public pages (claim links, prizes, privacy): copy buttons and confirmations, without the app's scripts. */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-copy]');
        if (!button) return;

        const field = document.querySelector(button.dataset.copy);
        if (!field) return;

        const done = function () {
            if (!button.dataset.label) button.dataset.label = button.textContent;
            button.textContent = button.dataset.copied || '✓';
            button.classList.add('copied');
            clearTimeout(button._restore);
            button._restore = setTimeout(function () {
                button.textContent = button.dataset.label;
                button.classList.remove('copied');
            }, 1600);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(done, function () {});
            return;
        }

        field.select();
        try { document.execCommand('copy'); done(); } catch (e) { }
    });

    document.addEventListener('submit', function (event) {
        const button = event.submitter;

        if (button && button.dataset.confirm && !window.confirm(button.dataset.confirm)) {
            event.preventDefault();
        }
    });

    /**
     * A key code on a viewer's page (views/viewer/_code.php): the eye
     * shows the whole code and hides it again; copy copies the whole code
     * whether it is shown or not.
     */
    document.addEventListener('click', function (event) {
        const eye = event.target.closest('[data-vk-code-eye]');
        if (eye) {
            const text = eye.closest('[data-vk-code]').querySelector('[data-vk-code-text]');
            const open = eye.getAttribute('aria-pressed') !== 'true';
            text.textContent = open ? text.dataset.full : text.dataset.masked;
            text.classList.toggle('shown', open);
            eye.setAttribute('aria-pressed', open ? 'true' : 'false');
            eye.title = open ? eye.dataset.hide : eye.dataset.show;
            return;
        }

        const copy = event.target.closest('[data-vk-code-copy]');
        if (!copy) return;

        const code = copy.closest('[data-vk-code]').querySelector('[data-vk-code-text]').dataset.full;
        const done = function () {
            copy.classList.add('copied');
            copy.title = copy.dataset.copied || '✓';
            clearTimeout(copy._restore);
            copy._restore = setTimeout(function () { copy.classList.remove('copied'); }, 1600);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(code).then(done, function () {});
            return;
        }

        const area = document.createElement('textarea');
        area.value = code;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.append(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) { }
        area.remove();
    });

    /**
     * "My prizes": the search box (accents and case ignored), the claimed /
     * pending choice and the channel chips narrow the cards down together.
     */
    const fold = function (text) {
        return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    };

    const filterPrizes = function () {
        const search = document.querySelector('[data-vk-search]');
        if (!search) return;

        const words = fold(search.value).split(/\s+/).filter(Boolean);
        const state = (document.querySelector('[data-vk-state]:checked') || {}).value || '';
        const chip = document.querySelector('[data-vk-channels] .on');
        const channel = chip ? chip.dataset.channel : '';
        let shown = 0;

        document.querySelectorAll('.vk-card[data-state]').forEach(function (card) {
            const text = card._vkText || (card._vkText = fold(card.dataset.search));
            const hide = (state !== '' && card.dataset.state !== state)
                || (channel !== '' && card.dataset.channel !== channel)
                || words.some(function (w) { return !text.includes(w); });
            card.hidden = hide;
            shown += hide ? 0 : 1;
        });

        const empty = document.querySelector('[data-vk-empty]');
        if (empty) empty.hidden = shown > 0;
    };

    document.addEventListener('input', function (event) {
        if (event.target.matches('[data-vk-search]')) filterPrizes();
    });

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-vk-state]')) filterPrizes();
        if (event.target.matches('input[data-autosubmit-file]') && event.target.files.length) event.target.form.requestSubmit();
    });

    document.addEventListener('click', function (event) {
        const chip = event.target.closest('[data-vk-channels] > [data-channel]');
        if (!chip) return;

        const row = chip.parentNode;
        const temp = row.querySelector('[data-vk-temp]');
        if (temp && temp !== chip) temp.remove();

        row.querySelectorAll(':scope > [data-channel]').forEach(function (b) {
            const on = b === chip;
            b.classList.toggle('on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        row.querySelectorAll('[data-vk-pick]').forEach(function (b) {
            b.setAttribute('aria-selected', b.dataset.vkPick === chip.dataset.channel ? 'true' : 'false');
        });
        filterPrizes();
    });

    /**
     * Many channels: only the ones won from most get a chip; "+N" opens a
     * searchable list of all of them. A channel picked there whose chip is
     * not showing gets a chip of its own for as long as it is chosen.
     */
    const channelPop = function (open) {
        const pop = document.querySelector('[data-vk-channel-pop]');
        const button = document.querySelector('[data-vk-more]');
        if (!pop || !button) return;

        pop.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            const search = pop.querySelector('[data-vk-channel-search]');
            search.value = '';
            pop.querySelectorAll('[data-vk-pick]').forEach(function (b) { b.hidden = false; });
            search.focus();
        }
    };

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-vk-more]')) {
            channelPop(document.querySelector('[data-vk-channel-pop]').hidden);
            return;
        }

        const pick = event.target.closest('[data-vk-pick]');
        if (pick) {
            const row = document.querySelector('[data-vk-channels]');
            const name = pick.dataset.vkPick;
            let chip = Array.from(row.querySelectorAll(':scope > [data-channel]')).find(function (b) {
                return b.dataset.channel === name && b.offsetParent !== null;
            });

            if (!chip) {
                const old = row.querySelector('[data-vk-temp]');
                if (old) old.remove();
                chip = document.createElement('button');
                chip.type = 'button';
                chip.dataset.channel = name;
                chip.dataset.vkTemp = '';
                chip.setAttribute('role', 'tab');
                chip.innerHTML = pick.innerHTML;
                row.firstElementChild.after(chip);
            }

            channelPop(false);
            chip.click();
            return;
        }

        if (!event.target.closest('[data-vk-channel-pop]')) channelPop(false);
    });

    document.addEventListener('input', function (event) {
        if (!event.target.matches('[data-vk-channel-search]')) return;

        const words = fold(event.target.value).split(/\s+/).filter(Boolean);
        event.target.closest('[data-vk-channel-pop]').querySelectorAll('[data-vk-pick]').forEach(function (b) {
            const text = fold(b.dataset.vkPick);
            b.hidden = words.some(function (w) { return !text.includes(w); });
        });
    });

    document.addEventListener('keydown', function (event) {
        const pop = document.querySelector('[data-vk-channel-pop]');
        if (event.key === 'Escape' && pop && !pop.hidden) {
            channelPop(false);
            document.querySelector('[data-vk-more]').focus();
        }
    });

    /**
     * A claimed prize opens into a dialog: it grows out of its card, then
     * unfolds its codes; closing shrinks it back into the card.
     */
    const still = window.matchMedia('(prefers-reduced-motion: reduce)');
    let openCard = null;

    const fromCard = function (modal, card) {
        const a = card.getBoundingClientRect();
        const b = modal.getBoundingClientRect();
        const scale = a.width / b.width;
        return 'translate(' + (a.left + a.width / 2 - (b.left + b.width / 2)) + 'px,' + (a.top + scale * b.height / 2 - (b.top + b.height / 2)) + 'px) scale(' + scale + ')';
    };

    const openPrize = function (card) {
        const modal = document.querySelector('[data-vk-modal]');
        if (!modal || openCard) return;

        const art = modal.querySelector('[data-vk-modal-art]');
        const head = modal.querySelector('[data-vk-modal-head]');
        const keys = modal.querySelector('[data-vk-modal-keys]');
        art.replaceChildren(card.querySelector('.vk-card-art').cloneNode(true));
        const body = card.querySelector('.vk-card-body').cloneNode(true);
        body.querySelector('.vk-card-foot').remove();
        body.querySelector('h3').id = 'vk-modal-title';
        head.replaceChildren(...body.childNodes);
        keys.firstElementChild.replaceChildren(card.querySelector('template[data-vk-keys]').content.cloneNode(true));
        keys.classList.remove('is-open');

        openCard = card;
        modal.showModal();
        card.classList.add('is-lifted');

        if (still.matches) {
            keys.classList.add('is-open');
            return;
        }

        modal.animate([{ transform: fromCard(modal, card), opacity: .4 }, { transform: 'none', opacity: 1 }],
            { duration: 320, easing: 'cubic-bezier(.2, .8, .2, 1)' }).finished.then(function () {
            keys.classList.add('is-open');
        });
    };

    const closePrize = function () {
        const modal = document.querySelector('[data-vk-modal]');
        if (!modal || !openCard) return;

        const card = openCard;
        const done = function () {
            modal.close();
            card.classList.remove('is-lifted');
            openCard = null;
            card.focus({ preventScroll: true });
        };

        modal.querySelector('[data-vk-modal-keys]').classList.remove('is-open');

        if (still.matches) {
            done();
            return;
        }

        modal.classList.add('is-closing');
        modal.animate([{ transform: 'none', opacity: 1 }, { transform: fromCard(modal, card), opacity: .2 }],
            { duration: 260, easing: 'cubic-bezier(.4, 0, .8, .4)', fill: 'forwards' }).finished.then(function (animation) {
            done();
            modal.classList.remove('is-closing');
            animation.cancel();
        });
    };

    document.addEventListener('click', function (event) {
        const card = event.target.closest('[data-vk-open]');
        if (card) {
            openPrize(card);
            return;
        }

        const modal = event.target.closest('[data-vk-modal]');
        if (modal && (event.target === modal || event.target.closest('[data-vk-close]'))) closePrize();
    });

    document.addEventListener('keydown', function (event) {
        const card = event.target.closest && event.target.closest('[data-vk-open]');
        if (card && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            openPrize(card);
        }
    });

    document.addEventListener('cancel', function (event) {
        if (event.target.matches('[data-vk-modal]')) {
            event.preventDefault();
            closePrize();
        }
    }, true);

    /**
     * Game profile (views/viewer/game.php): picking a look shows it on the
     * stage at once (the new hero attacks, the effect appears, a finale
     * makes the heroes attack); tabs switch the picker's slots, the one the
     * address names (#scenes) first; the save bar marks changes not saved
     * yet. Hovering a hero option plays its attack.
     */
    const playAttack = function (sprite) {
        if (!sprite || sprite.dataset.attackRow === undefined || still.matches) return;

        const idle = function () {
            sprite.style.setProperty('--row', sprite.dataset.row);
            sprite.style.setProperty('--count', sprite.dataset.count);
            sprite.classList.remove('is-once');
            sprite.style.animation = 'none';
            void sprite.offsetWidth;
            sprite.style.animation = '';
        };

        sprite.style.setProperty('--row', sprite.dataset.attackRow);
        sprite.style.setProperty('--count', sprite.dataset.attackCount);
        sprite.classList.add('is-once');
        sprite.style.animation = 'none';
        void sprite.offsetWidth;
        sprite.style.animation = '';
        sprite.addEventListener('animationend', function done(event) {
            if (event.animationName !== 'gp-frames') return;
            sprite.removeEventListener('animationend', done);
            idle();
        });
    };

    const stageSprites = function (form) {
        return Array.from(form.querySelectorAll('[data-gp-stage] [data-gp-look]:not([hidden]) [data-gp-sprite]'));
    };

    const gameDirty = function (form) {
        const now = new URLSearchParams(new FormData(form)).toString();
        form.querySelector('[data-gp-save]').classList.toggle('is-dirty', now !== form._gpStart);
    };

    document.querySelectorAll('[data-gp-twinkle]').forEach(function (spark) {
        if (still.matches || !spark.animate) return;
        try {
            const twinkle = JSON.parse(spark.dataset.gpTwinkle);
            spark.animate(twinkle.keyframes, { duration: twinkle.ms, delay: Number(spark.dataset.delay) || 0, easing: twinkle.easing, iterations: Infinity, fill: 'backwards' });
        } catch (e) { }
    });

    document.querySelectorAll('[data-gp-game]').forEach(function (form) {
        form.classList.add('js-tabs');
        form._gpStart = new URLSearchParams(new FormData(form)).toString();
        const wanted = location.hash.slice(1);
        const tab = (wanted && form.querySelector('[data-gp-tab="' + CSS.escape(wanted) + '"]')) || form.querySelector('[data-gp-tab]');
        if (!tab) return;
        form.querySelectorAll('[data-gp-tab]').forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
        form.querySelector('[data-gp-panel="' + tab.dataset.gpTab + '"]').classList.add('on');
    });

    document.addEventListener('click', function (event) {
        const tab = event.target.closest('[data-gp-tab]');
        if (tab) {
            const form = tab.closest('[data-gp-game]');
            form.querySelectorAll('[data-gp-tab]').forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
            form.querySelectorAll('[data-gp-panel]').forEach(function (p) { p.classList.toggle('on', p.dataset.gpPanel === tab.dataset.gpTab); });
            return;
        }

        const attack = event.target.closest('[data-gp-attack]');
        if (attack) stageSprites(attack.closest('[data-gp-game]')).forEach(playAttack);
    });

    document.addEventListener('change', function (event) {
        const input = event.target;
        const form = input.closest && input.closest('[data-gp-game]');
        if (!form || input.type !== 'radio') return;

        const stage = form.querySelector('[data-gp-stage]');

        if (input.name === 'melee' || input.name === 'ranged') {
            const spot = stage.querySelector('[data-gp-spot="' + input.name + '"]');
            spot.querySelectorAll('[data-gp-look]').forEach(function (look) { look.hidden = look.dataset.gpLook !== input.value; });
            playAttack(spot.querySelector('[data-gp-look]:not([hidden]) [data-gp-sprite]'));
            fitFinales(form, input.name, input.value);
        } else if (input.name === 'scene') {
            const option = input.closest('[data-gp-option]');
            stage.querySelectorAll('[data-gp-square]').forEach(function (square) {
                square.setAttribute('style', option.dataset[square.dataset.gpSquare] || '');
            });
        } else if (input.name === 'effect') {
            stage.querySelectorAll('[data-gp-effect]').forEach(function (layer) { layer.hidden = layer.dataset.gpEffect !== input.value; });
        } else if (input.name.indexOf('finale') === 0) {
            stageSprites(form).forEach(playAttack);
        }

        gameDirty(form);
    });

    /**
     * A side's finales follow its hero: those limited to other sides or
     * heroes hide, and a chosen one that no longer fits falls back to the
     * default; a hero that brings a finale of their own hides the choice
     * and shows that finale.
     */
    const fitFinales = function (form, side, hero) {
        const list = form.querySelector('[data-gp-finales="' + side + '"]');
        if (!list) return;

        const heroInput = form.querySelector('input[name="' + side + '"][value="' + hero + '"]');
        const own = heroInput ? heroInput.dataset.ownFinale || '' : '';
        list.querySelectorAll('[data-gp-own-finale]').forEach(function (option) {
            option.hidden = option.dataset.gpOwnFinale !== own || option.dataset.heroes.split(',').indexOf(hero) === -1;
        });

        let lost = false;
        list.querySelectorAll('[data-gp-finale]').forEach(function (option) {
            const sides = option.dataset.sides ? option.dataset.sides.split(',') : null;
            const heroes = option.dataset.heroes ? option.dataset.heroes.split(',') : null;
            const fits = !own && (!sides || sides.indexOf(side) !== -1) && (!heroes || heroes.indexOf(hero) !== -1);
            option.hidden = !fits;
            const radio = option.querySelector('input');
            if (!fits && radio.checked) {
                radio.checked = false;
                lost = true;
            }
        });

        const fallback = list.querySelector('[data-gp-finale][data-default]:not([hidden]) input');
        if (lost && fallback) fallback.checked = true;
    };

    /**
     * A finale's preview: the game's own preview page, in a dialog, in the
     * dungeon. The hero is the button's, else the one chosen on its side.
     */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-gp-preview]');
        if (button) {
            event.preventDefault();
            const dialog = document.querySelector('[data-gp-preview-dialog][data-game="' + button.dataset.game + '"]');
            if (!dialog) return;

            const form = button.closest('[data-gp-game]');
            const side = button.dataset.side;
            const hero = button.dataset.hero || (form && (form.querySelector('input[name="' + side + '"]:checked') || {}).value) || '';
            const url = new URL(dialog.dataset.url, location.href);
            url.searchParams.set('finale', button.dataset.gpPreview);
            url.searchParams.set('hero', hero);
            url.searchParams.set('side', side);
            url.searchParams.set('lang', document.documentElement.lang || 'en');
            url.searchParams.set('scene', 'dungeon');
            if (dialog.dataset.name) url.searchParams.set('name', dialog.dataset.name.slice(0, 25));
            dialog.querySelector('iframe').src = url.toString();
            dialog.showModal();
            return;
        }

        const dialog = event.target.closest('[data-gp-preview-dialog]');
        if (dialog && (event.target === dialog || event.target.closest('[data-gp-preview-close]'))) {
            dialog.close();
        }
    });

    document.addEventListener('close', function (event) {
        if (event.target.matches && event.target.matches('[data-gp-preview-dialog]')) {
            event.target.querySelector('iframe').src = 'about:blank';
        }
    }, true);

    document.addEventListener('mouseover', function (event) {
        const option = event.target.closest && event.target.closest('[data-gp-option]');
        if (!option || option.contains(event.relatedTarget)) return;
        playAttack(option.querySelector('[data-gp-sprite][data-attack-row]'));
    });

    /**
     * Public page background (views/viewer/public_edit.php): the chosen
     * file shows in the frame before it is sent; dragging moves it, the
     * slider zooms it around that point, and the hidden fields keep both.
     */
    const placeBackground = function (form) {
        const img = form.querySelector('[data-pp-image]');
        const x = form.querySelector('[data-pp-x]').value;
        const y = form.querySelector('[data-pp-y]').value;
        const zoom = form.querySelector('[data-pp-z]').value;
        img.style.objectPosition = x + '% ' + y + '%';
        img.style.transformOrigin = x + '% ' + y + '%';
        img.style.transform = 'scale(' + zoom + ')';
    };

    document.querySelectorAll('[data-pp-editor]').forEach(function (form) {
        const frame = form.querySelector('[data-pp-frame]');
        let drag = null;

        placeBackground(form);

        form.querySelector('[data-pp-file]').addEventListener('change', function (event) {
            const file = event.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function () {
                form.querySelector('[data-pp-image]').src = reader.result;
                form.querySelector('[data-pp-x]').value = 50;
                form.querySelector('[data-pp-y]').value = 50;
                form.querySelector('[data-pp-z]').value = 1;
                form.querySelector('[data-pp-zoom]').value = 1;
                frame.hidden = false;
                form.querySelector('[data-pp-zoom-row]').hidden = false;
                form.querySelector('[data-pp-save]').hidden = false;
                placeBackground(form);
            };
            reader.readAsDataURL(file);
        });

        form.querySelector('[data-pp-zoom]').addEventListener('input', function (event) {
            form.querySelector('[data-pp-z]').value = event.target.value;
            placeBackground(form);
        });

        frame.addEventListener('pointerdown', function (event) {
            drag = { x: event.clientX, y: event.clientY };
            frame.setPointerCapture(event.pointerId);
            frame.classList.add('is-dragging');
        });

        frame.addEventListener('pointermove', function (event) {
            if (!drag) return;
            const zoom = Number(form.querySelector('[data-pp-z]').value) || 1;
            const box = frame.getBoundingClientRect();
            ['x', 'y'].forEach(function (axis) {
                const field = form.querySelector('[data-pp-' + axis + ']');
                const delta = axis === 'x' ? (event.clientX - drag.x) / box.width : (event.clientY - drag.y) / box.height;
                field.value = Math.max(0, Math.min(100, Number(field.value) - delta * 100 / zoom)).toFixed(2);
            });
            drag = { x: event.clientX, y: event.clientY };
            placeBackground(form);
        });

        ['pointerup', 'pointercancel'].forEach(function (type) {
            frame.addEventListener(type, function () {
                drag = null;
                frame.classList.remove('is-dragging');
            });
        });
    });

    document.addEventListener('click', function (event) {
        const copy = event.target.closest('[data-pp-copy]');
        if (!copy) return;
        const link = copy.parentNode.querySelector('[data-pp-link]').value;
        if (copy.dataset.busy) return;
        const done = function () {
            const label = copy.innerHTML;
            copy.dataset.busy = '1';
            copy.textContent = copy.dataset.copied || '✓';
            setTimeout(function () {
                copy.innerHTML = label;
                delete copy.dataset.busy;
            }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(link).then(done, function () {});
        } else {
            copy.parentNode.querySelector('[data-pp-link]').select();
            try { document.execCommand('copy'); done(); } catch (e) { }
        }
    });
})();
