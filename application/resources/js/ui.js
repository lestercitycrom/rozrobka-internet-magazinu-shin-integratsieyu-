const one = (selector, root = document) => root.querySelector(selector);
const all = (selector, root = document) => [...root.querySelectorAll(selector)];

const setExpanded = (button, value) => button?.setAttribute('aria-expanded', String(value));

const initMobileMenu = () => {
    const button = one('[data-menu-toggle]');
    const menu = one('[data-mobile-menu]');
    if (!button || !menu) return;

    const close = ({ restoreFocus = false } = {}) => {
        menu.classList.remove('is-open');
        setExpanded(button, false);
        if (restoreFocus) button.focus();
    };

    button.addEventListener('click', () => {
        const open = !menu.classList.contains('is-open');
        menu.classList.toggle('is-open', open);
        setExpanded(button, open);
        if (open) one('summary, a', menu)?.focus();
    });
    menu.addEventListener('click', (event) => {
        if (event.target instanceof HTMLAnchorElement) close();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.classList.contains('is-open')) close({ restoreFocus: true });
    });
};

const initStickyHeader = () => {
    const header = one('[data-site-header]');
    if (!header) return;

    let scheduled = false;
    const update = () => {
        header.classList.toggle('is-scrolled', window.scrollY > 12);
        scheduled = false;
    };

    window.addEventListener('scroll', () => {
        if (scheduled) return;
        scheduled = true;
        window.requestAnimationFrame(update);
    }, { passive: true });
    update();
};

const initDesktopMegaMenu = () => {
    const desktop = window.matchMedia('(min-width: 1181px)');

    all('[data-mega-menu]').forEach((root) => {
        const toggle = one('[data-mega-menu-toggle]', root);
        const panel = one('[data-mega-menu-panel]', root);
        if (!toggle || !panel) return;
        let pinnedOpen = false;

        const setOpen = (open, { restoreFocus = false } = {}) => {
            if (restoreFocus) toggle.focus();
            root.classList.toggle('is-open', open);
            setExpanded(toggle, open);
            panel.setAttribute('aria-hidden', String(!open));
            panel.toggleAttribute('inert', !open);
        };

        toggle.addEventListener('click', () => {
            pinnedOpen = !pinnedOpen;
            setOpen(pinnedOpen);
        });
        root.addEventListener('mouseenter', () => { if (desktop.matches) setOpen(true); });
        root.addEventListener('mouseleave', () => {
            if (desktop.matches && !pinnedOpen && !root.matches(':focus-within')) setOpen(false);
        });
        root.addEventListener('focusin', () => { if (desktop.matches) setOpen(true); });
        root.addEventListener('focusout', () => window.requestAnimationFrame(() => {
            if (!pinnedOpen && !root.matches(':focus-within')) setOpen(false);
        }));
        root.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !root.classList.contains('is-open')) return;
            event.preventDefault();
            pinnedOpen = false;
            setOpen(false, { restoreFocus: true });
        });
        document.addEventListener('pointerdown', (event) => {
            if (event.target instanceof Node && !root.contains(event.target)) {
                pinnedOpen = false;
                setOpen(false);
            }
        });
        desktop.addEventListener('change', () => {
            pinnedOpen = false;
            setOpen(false);
        });
        root.setAttribute('data-mega-menu-ready', '');
        setOpen(false);
    });
};

const initHeaderCatalogSearch = () => {
    all('[data-catalog-search]').forEach((root) => {
        const toggle = one('[data-catalog-search-toggle]', root);
        const panel = one('[data-catalog-search-panel]', root);
        if (!toggle || !panel) return;
        let focusTimer;

        const setOpen = (open, { restoreFocus = false } = {}) => {
            window.clearTimeout(focusTimer);
            root.classList.toggle('is-open', open);
            setExpanded(toggle, open);
            panel.setAttribute('aria-hidden', String(!open));
            if (open) {
                focusTimer = window.setTimeout(() => {
                    if (root.classList.contains('is-open') && !panel.matches(':focus-within')) one('input', panel)?.focus();
                }, 170);
            }
            if (restoreFocus) toggle.focus();
        };

        toggle.addEventListener('click', () => setOpen(!root.classList.contains('is-open')));
        root.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || !root.classList.contains('is-open')) return;
            event.preventDefault();
            setOpen(false, { restoreFocus: true });
        });
        document.addEventListener('pointerdown', (event) => {
            if (event.target instanceof Node && !root.contains(event.target)) setOpen(false);
        });
    });
};

const initFooterGroups = () => {
    const footer = one('[data-footer-groups]');
    if (!footer) return;

    const mobile = window.matchMedia('(max-width: 640px)');
    const groups = all('[data-footer-group]', footer);

    const setExpanded = (group, expanded) => {
        const button = one('[data-footer-toggle]', group);
        const links = one('[data-footer-links]', group);
        if (!button || !links) return;
        button.setAttribute('aria-expanded', String(expanded));
        links.hidden = mobile.matches ? !expanded : false;
    };

    groups.forEach((group) => {
        one('[data-footer-toggle]', group)?.addEventListener('click', () => {
            const button = one('[data-footer-toggle]', group);
            setExpanded(group, button?.getAttribute('aria-expanded') !== 'true');
        });
    });

    const sync = () => {
        footer.classList.add('is-enhanced');
        groups.forEach((group) => setExpanded(group, !mobile.matches));
    };

    mobile.addEventListener('change', sync);
    sync();
};

const initProductionFilters = () => {
    const desktop = window.matchMedia('(min-width: 1101px)');
    const states = new WeakMap();

    // Keep the existing desktop disclosure untouched; its sheet presentation is
    // modal only while the same <details> is open below the desktop breakpoint.

    const stateFor = (details) => {
        if (!states.has(details)) {
            states.set(details, {
                active: false,
                applyPending: false,
                inertSnapshots: [],
                opener: null,
                overflow: '',
            });
        }
        return states.get(details);
    };
    const dialogFor = (details) => one('[data-mobile-filter-dialog]', details);
    const focusableIn = (dialog) => all(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex]:not([tabindex="-1"])',
        dialog,
    ).filter((element) => {
        if (!(element instanceof HTMLElement) || element.hidden || element.closest('[inert]')) return false;
        const style = window.getComputedStyle(element);
        const bounds = element.getBoundingClientRect();
        return style.display !== 'none' && style.visibility !== 'hidden' && bounds.width > 0 && bounds.height > 0;
    });
    const setBackgroundInert = (details, state) => {
        let branch = details;
        while (branch.parentElement) {
            const parent = branch.parentElement;
            Array.from(parent.children).forEach((sibling) => {
                if (sibling === branch || !(sibling instanceof HTMLElement)) return;
                state.inertSnapshots.push({ element: sibling, inert: sibling.inert });
                sibling.inert = true;
            });
            if (parent === document.body) break;
            branch = parent;
        }
    };
    const clearDialogSemantics = (details) => {
        const dialog = dialogFor(details);
        dialog?.removeAttribute('role');
        dialog?.removeAttribute('aria-modal');
        dialog?.removeAttribute('aria-labelledby');
    };
    const deactivate = (details, { restoreFocus = false } = {}) => {
        const state = stateFor(details);
        clearDialogSemantics(details);
        if (state.active) {
            state.inertSnapshots.forEach(({ element, inert }) => {
                if (element.isConnected) element.inert = inert;
            });
            state.inertSnapshots = [];
            document.body.style.overflow = state.overflow;
            state.active = false;
        }
        if (restoreFocus) {
            const target = state.opener?.isConnected ? state.opener : one('summary', details);
            target?.focus();
        }
        state.opener = null;
    };
    const activate = (details) => {
        const dialog = dialogFor(details);
        if (!(dialog instanceof HTMLElement) || desktop.matches || !details.open) return;
        const state = stateFor(details);
        dialog.setAttribute('role', 'dialog');
        dialog.setAttribute('aria-modal', 'true');
        const title = one('[id]', dialog);
        if (title?.id) dialog.setAttribute('aria-labelledby', title.id);
        if (!state.active) {
            state.active = true;
            state.opener = one('summary', details);
            state.overflow = document.body.style.overflow;
            setBackgroundInert(details, state);
            document.body.style.overflow = 'hidden';
        }
        window.requestAnimationFrame(() => {
            if (details.open && !desktop.matches && !dialog.matches(':focus-within')) {
                (one('[data-filter-details-close]', dialog) || focusableIn(dialog)[0] || dialog).focus();
            }
        });
    };
    const close = (details, { restoreFocus = false } = {}) => {
        stateFor(details).applyPending = false;
        details.open = false;
        deactivate(details, { restoreFocus });
    };

    const sync = () => {
        all('[data-mobile-filter]').forEach((details) => {
            if (!(details instanceof HTMLDetailsElement)) return;
            if (desktop.matches) {
                stateFor(details).applyPending = false;
                deactivate(details);
                details.open = true;
            } else if (details.open) {
                activate(details);
            } else {
                deactivate(details);
            }
            details.dataset.filterReady = 'true';
        });
    };

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;
        const button = event.target.closest('[data-filter-details-close]');
        if (!button) return;
        const details = button.closest('[data-mobile-filter]');
        if (!(details instanceof HTMLDetailsElement)) return;
        close(details, { restoreFocus: true });
    });

    document.addEventListener('toggle', (event) => {
        const details = event.target;
        if (!(details instanceof HTMLDetailsElement) || !details.matches('[data-mobile-filter]')) return;
        if (details.open && !desktop.matches) {
            activate(details);
            return;
        }
        const state = stateFor(details);
        const focusResults = state.applyPending && !desktop.matches;
        state.applyPending = false;
        deactivate(details);
        if (focusResults) one('[data-catalog-live-results] .et-result-count')?.focus({ preventScroll: true });
    }, true);

    document.addEventListener('submit', (event) => {
        if (!(event.target instanceof HTMLFormElement) || !event.target.matches('[data-catalog-live-form]')) return;
        const details = event.target.closest('[data-mobile-filter]');
        if (details instanceof HTMLDetailsElement && details.open && !desktop.matches) {
            stateFor(details).applyPending = true;
        }
    });

    document.addEventListener('keydown', (event) => {
        if (desktop.matches) return;
        const details = one('[data-mobile-filter][open]');
        if (!(details instanceof HTMLDetailsElement)) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close(details, { restoreFocus: true });
            return;
        }
        if (event.key !== 'Tab') return;
        const dialog = dialogFor(details);
        if (!(dialog instanceof HTMLElement)) return;
        const focusable = focusableIn(dialog);
        if (focusable.length === 0) {
            event.preventDefault();
            dialog.tabIndex = -1;
            dialog.focus();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    });

    desktop.addEventListener('change', sync);
    sync();
};

const initTabs = () => {
    all('[data-tabs]').forEach((root) => {
        const tabs = all('[role="tab"]', root);
        const panels = all('[role="tabpanel"]', root);
        if (!tabs.length) return;
        const activate = (tab) => {
            tabs.forEach((item) => {
                const active = item === tab;
                item.setAttribute('aria-selected', String(active));
                item.tabIndex = active ? 0 : -1;
            });
            panels.forEach((panel) => { panel.hidden = panel.id !== tab.getAttribute('aria-controls'); });
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                let next = index;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;
                tabs[next].focus();
                activate(tabs[next]);
            });
        });
    });
};

const initBookingFlow = () => {
    all('[data-production-booking]').forEach((root) => {
        const panels = all('[data-booking-panel]', root);
        const steps = all('[data-booking-step]', root);
        if (panels.length < 2) return;
        // A server-side validation response always reopens the first production step.
        // All values remain in their original fields through Laravel old(), while the
        // global alert explains that the request needs attention.
        const hasServerErrors = Boolean(one('[data-testid="request-errors"]', root));
        let index = 0;
        let syncBookingModeForVehicleCount = () => {};
        if (hasServerErrors) root.dataset.serverErrors = 'true';

        const availability = one('[data-booking-availability]', root);
        if (availability) {
            const slotContainer = one('[data-booking-slots]', availability);
            const periodContainer = one('[data-booking-period]', availability);
            const slotSelect = one('[data-booking-slot-select]', availability);
            const modeSelect = one('[data-public-booking-mode]', root);
            const periodInputs = all('[name="preferred_time_start"], [name="preferred_time_end"]', periodContainer || availability);
            const dateInput = one('[name="preferred_date"]', root);
            const status = one('[data-booking-availability-status]', availability);
            const timePanel = availability.closest('[data-booking-panel]');
            const timeNext = one('[data-booking-next]', timePanel);
            let fetchSequence = 0;
            let scheduleConfigured = availability.dataset.initialConfigured === 'true';

            const syncMode = () => {
                const exactOption = modeSelect ? one('option[value="exact"]', modeSelect) : null;
                const tooManyVehicles = Number(one('[data-car-count]', root)?.value || 1) > 2;
                const exactLimit = one('[data-exact-vehicle-limit]', root);
                if (exactLimit) exactLimit.hidden = !tooManyVehicles;
                if (exactOption) exactOption.disabled = !scheduleConfigured || tooManyVehicles;
                if (modeSelect && (!scheduleConfigured || tooManyVehicles) && modeSelect.value === 'exact') modeSelect.value = 'period';
                const exact = scheduleConfigured && !tooManyVehicles && modeSelect?.value === 'exact';
                const period = modeSelect?.value === 'period';
                if (slotContainer) slotContainer.hidden = !exact;
                if (periodContainer) periodContainer.hidden = !period;
                if (slotSelect) {
                    slotSelect.disabled = !exact;
                    slotSelect.required = exact;
                }
                periodInputs.forEach((input) => {
                    input.disabled = !period;
                    input.required = period;
                });
            };
            syncBookingModeForVehicleCount = syncMode;
            const setConfigured = (configured) => {
                scheduleConfigured = configured;
                syncMode();
            };
            const resetSlots = (message) => {
                if (!slotSelect) return;
                slotSelect.replaceChildren(new Option(availability.dataset.placeholder || '', ''));
                if (status) status.textContent = message;
            };
            const loadAvailability = async () => {
                const date = dateInput?.value;
                const fulfilment = one('[name="fulfilment"]:checked', root)?.value;
                if (!date || !fulfilment || !slotSelect) {
                    resetSlots(availability.dataset.selectDate || '');
                    return;
                }

                const sequence = ++fetchSequence;
                timeNext?.setAttribute('disabled', '');
                availability.setAttribute('aria-busy', 'true');
                resetSlots(availability.dataset.loading || '');
                try {
                    const url = new URL(availability.dataset.endpoint, window.location.origin);
                    url.searchParams.set('date', date);
                    url.searchParams.set('fulfilment', fulfilment);
                    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) throw new Error(`Availability ${response.status}`);
                    const payload = await response.json();
                    if (sequence !== fetchSequence) return;

                    const configured = payload.configured === true;
                    setConfigured(configured);
                    if (!configured || modeSelect?.value !== 'exact') return;

                    const oldSlot = slotSelect.dataset.oldSlot || slotSelect.value;
                    resetSlots((payload.slots || []).length ? '' : availability.dataset.empty || '');
                    (payload.slots || []).forEach((slot) => {
                        const option = new Option(slot.label, slot.key);
                        option.selected = oldSlot === slot.key;
                        slotSelect.add(option);
                    });
                    slotSelect.dataset.oldSlot = '';
                } catch {
                    if (sequence !== fetchSequence) return;
                    // Fail closed. If a schedule exists, the server will never
                    // accept a free-text value in place of a real slot.
                    setConfigured(true);
                    resetSlots(availability.dataset.loadError || '');
                } finally {
                    if (sequence === fetchSequence) {
                        timeNext?.removeAttribute('disabled');
                        availability.removeAttribute('aria-busy');
                    }
                }
            };

            syncMode();
            modeSelect?.addEventListener('change', () => {
                syncMode();
                if (modeSelect.value === 'exact') loadAvailability();
            });
            dateInput?.addEventListener('change', loadAvailability);
            all('[name="fulfilment"]', root).forEach((field) => field.addEventListener('change', loadAvailability));
            if (dateInput?.value) loadAvailability();
        }

        let seasonalPrices = {};
        try { seasonalPrices = JSON.parse(root.dataset.seasonalPrices || '{}'); } catch { seasonalPrices = {}; }
        const carCount = one('[data-car-count]', root);
        const vehicleBlocks = all('[data-seasonal-vehicle]', root);
        const addVehicle = one('[data-add-vehicle]', root);
        const vehicleCountStatus = one('[data-vehicle-count-status]', root);
        const activeVehicleBlocks = () => vehicleBlocks.filter((vehicle) => !vehicle.hidden);
        const syncStorageRegistrations = () => {
            vehicleBlocks.forEach((vehicle) => {
                const plan = one('[data-storage-plan]', vehicle);
                const registration = one('[data-storage-registration]', vehicle);
                if (registration) registration.required = !vehicle.hidden && plan?.value !== 'none';
            });
        };
        const syncVehicleTypeOptions = () => {
            const workshop = one('[name="fulfilment"]:checked', root)?.value === 'workshop';
            activeVehicleBlocks().forEach((vehicle) => {
                const select = one('[data-vehicle-field="vehicle_type"]', vehicle);
                if (!(select instanceof HTMLSelectElement)) return;
                all('option', select).forEach((option) => {
                    option.disabled = workshop && option.value !== 'passenger';
                });
                if (workshop && select.value !== 'passenger') select.value = 'passenger';
            });
        };
        const resetVehicle = (vehicle) => {
            all('[data-vehicle-field]', vehicle).forEach((field) => {
                if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
                const defaults = { vehicle_type: 'passenger', rim_band: 'unknown', storage_plan: 'none' };
                field.value = defaults[field.dataset.vehicleField] || '';
            });
        };
        const copyVehicle = (source, target) => {
            all('[data-vehicle-field]', target).forEach((targetField) => {
                const sourceField = one(`[data-vehicle-field="${targetField.dataset.vehicleField}"]`, source);
                if (sourceField && 'value' in sourceField && 'value' in targetField) targetField.value = sourceField.value;
            });
        };
        const syncVehicles = () => {
            if (!carCount || !vehicleBlocks.length) return;
            const count = Math.max(1, Math.min(vehicleBlocks.length, Number(carCount.value || 1)));
            carCount.value = String(count);
            vehicleBlocks.forEach((vehicle, vehicleIndex) => {
                const enabled = vehicleIndex < count;
                vehicle.hidden = !enabled;
                all('input, select, textarea', vehicle).forEach((field) => {
                    field.disabled = !enabled;
                    if (field.dataset.vehicleField) {
                        field.required = enabled && ['vehicle', 'vehicle_type', 'rim_band', 'storage_plan'].includes(field.dataset.vehicleField);
                    }
                });
            });
            if (addVehicle) addVehicle.disabled = count >= vehicleBlocks.length;
            if (vehicleCountStatus) vehicleCountStatus.textContent = `${count} / ${vehicleBlocks.length}`;
            syncStorageRegistrations();
            syncBookingModeForVehicleCount();
        };
        const priceRange = (vehicle) => {
            const value = (name, fallback) => one(`[data-vehicle-field="${name}"]`, vehicle)?.value || fallback;
            const fulfilment = one('[name="fulfilment"]:checked', root)?.value || 'workshop';
            const vehicleType = value('vehicle_type', 'passenger');
            const rimBand = value('rim_band', 'unknown');
            const storagePlan = value('storage_plan', 'none');
            let baseCodes;
            if (vehicleType !== 'passenger') {
                if (fulfilment !== 'mobile' || activeVehicleBlocks().length > 1 || ['new', 'renew'].includes(storagePlan)) return null;
                baseCodes = [vehicleType === 'large_vehicle' ? 'mobile-large-vehicle' : 'mobile-six-wheels'];
            } else {
                const rims = rimBand === 'unknown' ? ['r15', 'r16-r18', 'r19'] : [rimBand];
                baseCodes = rims.map((rim) => `${fulfilment}-${rim}`);
            }
            const storageCodes = !['new', 'renew'].includes(storagePlan)
                ? []
                : (rimBand === 'unknown' ? ['r15', 'r16-r18', 'r19'] : [rimBand]).map((rim) => (fulfilment === 'workshop' ? 'hotel-workshop-' : 'hotel-') + rim);
            const base = baseCodes.map((code) => Number(seasonalPrices[code])).filter(Number.isFinite);
            const storage = storageCodes.map((code) => Number(seasonalPrices[code])).filter(Number.isFinite);
            if (base.length !== baseCodes.length || storage.length !== storageCodes.length) return null;
            return [Math.min(...base) + (storage.length ? Math.min(...storage) : 0), Math.max(...base) + (storage.length ? Math.max(...storage) : 0)];
        };
        const updateSeasonalQuote = () => {
            const quote = one('[data-seasonal-quote]', root);
            const quoteText = one('[data-seasonal-quote-text]', root);
            const summary = one('[data-seasonal-summary-price]', root);
            if (!quote || !quoteText || !summary) return;
            const ranges = activeVehicleBlocks().map(priceRange);
            let text = quote.dataset.unavailableTemplate || '—';
            if (ranges.every(Boolean)) {
                const minimum = ranges.reduce((sum, range) => sum + range[0], 0) / 100;
                const maximum = ranges.reduce((sum, range) => sum + range[1], 0) / 100;
                const formattedMin = new Intl.NumberFormat(document.documentElement.lang || 'nb-NO').format(minimum);
                const formattedMax = new Intl.NumberFormat(document.documentElement.lang || 'nb-NO').format(maximum);
                const template = minimum === maximum ? quote.dataset.exactTemplate : quote.dataset.rangeTemplate;
                text = template.replace(':min', formattedMin).replace(':max', formattedMax);
            }
            quoteText.textContent = text;
            summary.textContent = text;
        };

        const updateSummary = () => {
            all('[data-summary-field]', root).forEach((target) => {
                const name = target.dataset.summaryField;
                const checked = one(`[name="${CSS.escape(name)}"]:checked`, root);
                const field = checked || one(`[name="${CSS.escape(name)}"]`, root);
                if (!field) return;
                let value = field.value?.trim() || target.dataset.emptyLabel || '—';
                if (field instanceof HTMLInputElement && field.type === 'checkbox') {
                    value = field.checked
                        ? field.closest('label')?.querySelector('strong')?.textContent?.trim() || field.value
                        : target.dataset.emptyLabel || '—';
                } else if (field instanceof HTMLSelectElement) {
                    value = field.selectedOptions[0]?.textContent?.trim() || value;
                } else if (checked) {
                    value = checked.closest('label')?.querySelector('strong')?.textContent?.trim() || value;
                }
                target.textContent = value;
            });
            syncStorageRegistrations();
            syncVehicleTypeOptions();
            updateSeasonalQuote();
        };
        const show = (next, userInitiated = false) => {
            index = Math.max(0, Math.min(panels.length - 1, next));
            panels.forEach((panel, i) => panel.classList.toggle('is-active', i === index));
            steps.forEach((step, i) => {
                step.classList.toggle('is-active', i === index);
                step.classList.toggle('is-complete', i < index);
                step.setAttribute('aria-current', i === index ? 'step' : 'false');
            });
            updateSummary();
            if (userInitiated) {
                one('h2', panels[index])?.focus({ preventScroll: true });
                root.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
            }
        };
        const panelIsValid = () => {
            const fields = all('input, select, textarea', panels[index]).filter((field) => !field.disabled && field.type !== 'hidden');
            const invalid = fields.find((field) => !field.checkValidity());
            if (!invalid) return true;
            invalid.reportValidity();
            invalid.focus();
            return false;
        };

        all('[data-booking-next]', root).forEach((button) => button.addEventListener('click', () => {
            if (panelIsValid()) show(index + 1, true);
        }));
        all('[data-booking-back]', root).forEach((button) => button.addEventListener('click', () => show(index - 1, true)));
        addVehicle?.addEventListener('click', () => {
            if (!carCount || Number(carCount.value) >= vehicleBlocks.length) return;
            carCount.value = String(Number(carCount.value) + 1);
            syncVehicles();
            updateSummary();
        });
        all('[data-remove-vehicle]', root).forEach((button) => button.addEventListener('click', () => {
            if (!carCount) return;
            const count = Number(carCount.value || 1);
            const block = button.closest('[data-seasonal-vehicle]');
            const removeIndex = vehicleBlocks.indexOf(block);
            if (removeIndex < 1 || removeIndex >= count) return;
            for (let vehicleIndex = removeIndex; vehicleIndex < count - 1; vehicleIndex += 1) {
                copyVehicle(vehicleBlocks[vehicleIndex + 1], vehicleBlocks[vehicleIndex]);
            }
            resetVehicle(vehicleBlocks[count - 1]);
            carCount.value = String(Math.max(1, count - 1));
            syncVehicles();
            updateSummary();
        }));
        root.addEventListener('input', updateSummary);
        root.addEventListener('change', updateSummary);
        root.dataset.enhanced = 'true';
        syncVehicles();
        show(index);
    });
};

const initConditionalAddress = () => {
    all('[data-fulfilment-controller]').forEach((controller) => {
        const form = controller.closest('form');
        const address = form?.querySelector('[data-mobile-address]');
        if (!form || !address) return;
        const update = () => {
            const checked = form.querySelector('[name="fulfilment"]:checked');
            const select = form.querySelector('select[name="fulfilment"]');
            const value = checked?.value || select?.value;
            const isMobile = value === 'mobile';
            const input = address.querySelector('[name="address"]');
            address.hidden = !isMobile;
            address.setAttribute('aria-hidden', String(!isMobile));
            if (input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement) {
                input.required = isMobile;
            }
        };
        controller.addEventListener('change', update);
        update();
    });
};

const initRequestErrorFocus = () => {
    all('form[data-testid="generic-service-request"], form[data-testid="checkout-form"]').forEach((form) => {
        if (!one('[data-testid="request-errors"]', form)) return;
        const firstInvalidField = one('[aria-invalid="true"]', form);
        if (!(firstInvalidField instanceof HTMLElement)) return;
        window.requestAnimationFrame(() => firstInvalidField.focus());
    });
};

let modalScrollLockDepth = 0;
let modalScrollSnapshot = null;

const lockModalBackground = () => {
    if (modalScrollLockDepth === 0) {
        const scrollbarWidth = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
        modalScrollSnapshot = {
            overflow: document.body.style.overflow,
            paddingRight: document.body.style.paddingRight,
        };
        const currentPadding = Number.parseFloat(window.getComputedStyle(document.body).paddingRight || '0') || 0;
        document.body.style.overflow = 'hidden';
        if (scrollbarWidth > 0) document.body.style.paddingRight = `${currentPadding + scrollbarWidth}px`;
    }
    modalScrollLockDepth += 1;
};

const unlockModalBackground = () => {
    modalScrollLockDepth = Math.max(0, modalScrollLockDepth - 1);
    if (modalScrollLockDepth !== 0 || !modalScrollSnapshot) return;
    document.body.style.overflow = modalScrollSnapshot.overflow;
    document.body.style.paddingRight = modalScrollSnapshot.paddingRight;
    modalScrollSnapshot = null;
};

const notifyModalState = () => {
    window.dispatchEvent(new CustomEvent('et:modal-statechange', {
        detail: { open: modalScrollLockDepth > 0, depth: modalScrollLockDepth },
    }));
};

const dialogFocusable = (dialog) => all(
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    dialog,
).filter((element) => {
    if (!(element instanceof HTMLElement) || element.hidden) return false;
    const style = window.getComputedStyle(element);
    const bounds = element.getBoundingClientRect();
    return style.display !== 'none' && style.visibility !== 'hidden' && bounds.width > 0 && bounds.height > 0;
});

const createModalDialog = (dialog, { closeSelector, onOpen = () => {}, onClose = () => {} }) => {
    if (typeof HTMLDialogElement === 'undefined' || !(dialog instanceof HTMLDialogElement)) return null;

    let returnFocus = null;
    let ownsScrollLock = false;

    const close = () => {
        if (dialog.open) dialog.close();
    };
    const open = (opener) => {
        if (dialog.open) return;
        returnFocus = opener instanceof HTMLElement ? opener : document.activeElement;
        dialog.showModal();
        lockModalBackground();
        ownsScrollLock = true;
        notifyModalState();
        onOpen();
        (one(closeSelector, dialog) || dialogFocusable(dialog)[0] || dialog).focus();
    };

    all(closeSelector, dialog).forEach((button) => button.addEventListener('click', close));
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.key !== 'Tab') return;
        const focusable = dialogFocusable(dialog);
        if (focusable.length === 0) {
            event.preventDefault();
            dialog.focus();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) close();
    });
    dialog.addEventListener('close', () => {
        if (ownsScrollLock) {
            unlockModalBackground();
            ownsScrollLock = false;
            notifyModalState();
        }
        onClose();
        if (returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus();
        returnFocus = null;
    });

    return { open, close };
};

const initPromotionMediaFallbacks = () => {
    all('[data-media-fallback-image]').forEach((image) => {
        if (!(image instanceof HTMLImageElement)) return;
        const card = image.closest('[data-testid="homepage-promotion"]');
        if (!card) return;
        const showFallback = () => {
            image.hidden = true;
            card.classList.add('has-media-error');
        };
        image.addEventListener('error', showFallback, { once: true });
        if (image.complete && image.naturalWidth === 0) showFallback();
    });
};

const initPromotionCarousels = () => {
    all('[data-promotion-carousel]').forEach((root) => {
        const track = one('[data-promotion-track]', root);
        const cards = track ? all('[data-testid="homepage-promotion"]', track) : [];
        const section = root.closest('[data-testid="homepage-promotions"]');
        const previous = section ? one('[data-promotion-previous]', section) : null;
        const next = section ? one('[data-promotion-next]', section) : null;
        const controls = section ? one('[data-promotion-controls]', section) : null;
        const status = one('[data-promotion-status]', root);
        if (!track || cards.length < 2 || !previous || !next) return;

        let firstVisible = 0;
        let cardOverlayOpen = false;
        let resizeFrame = 0;
        let touchStart = null;
        const visibleCount = () => {
            if (window.matchMedia('(min-width: 1200px)').matches) return 3;
            if (window.matchMedia('(min-width: 768px)').matches) return 2;
            return 1;
        };
        const render = () => {
            const visible = Math.min(cards.length, visibleCount());
            const maximum = Math.max(0, cards.length - visible);
            const hasOverflow = maximum > 0;
            firstVisible = Math.min(Math.max(0, firstVisible), maximum);
            root.style.setProperty('--cards-visible', String(visible));

            const firstCard = cards[0];
            const computedTrack = window.getComputedStyle(track);
            const gap = Number.parseFloat(computedTrack.columnGap || computedTrack.gap || '0') || 0;
            const step = firstCard.getBoundingClientRect().width + gap;
            track.style.transform = hasOverflow ? `translate3d(-${firstVisible * step}px, 0, 0)` : '';
            if (controls) controls.hidden = !hasOverflow;
            previous.hidden = !hasOverflow;
            next.hidden = !hasOverflow;
            previous.disabled = cardOverlayOpen || firstVisible === 0;
            next.disabled = cardOverlayOpen || firstVisible === maximum;

            cards.forEach((card, index) => {
                const visibleNow = index >= firstVisible && index < firstVisible + visible;
                card.toggleAttribute('inert', !visibleNow);
                card.setAttribute('aria-hidden', String(!visibleNow));
            });

            if (status) {
                status.hidden = !hasOverflow;
                const range = visible === 1
                    ? String(firstVisible + 1)
                    : `${firstVisible + 1}–${Math.min(firstVisible + visible, cards.length)}`;
                status.textContent = (status.dataset.statusTemplate || '')
                    .replace('__CURRENT__', range)
                    .replace('__TOTAL__', String(cards.length));
            }
        };

        const move = (direction) => {
            if (cardOverlayOpen) return;
            const maximum = Math.max(0, cards.length - Math.min(cards.length, visibleCount()));
            firstVisible = Math.min(maximum, Math.max(0, firstVisible + direction));
            render();
        };

        previous.addEventListener('click', () => move(-1));
        next.addEventListener('click', () => move(1));
        track.addEventListener('touchstart', (event) => {
            if (cardOverlayOpen) {
                touchStart = null;
                return;
            }
            if (event.touches.length !== 1) {
                touchStart = null;
                return;
            }
            touchStart = { x: event.touches[0].clientX, y: event.touches[0].clientY };
        }, { passive: true });
        track.addEventListener('touchend', (event) => {
            if (!touchStart || event.changedTouches.length !== 1) {
                touchStart = null;
                return;
            }
            const deltaX = event.changedTouches[0].clientX - touchStart.x;
            const deltaY = event.changedTouches[0].clientY - touchStart.y;
            const threshold = Math.max(36, root.getBoundingClientRect().width * 0.08);
            touchStart = null;
            if (Math.abs(deltaX) < threshold || Math.abs(deltaX) <= Math.abs(deltaY) * 1.25) return;
            move(deltaX < 0 ? 1 : -1);
        }, { passive: true });
        track.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });
        window.addEventListener('resize', () => {
            window.cancelAnimationFrame(resizeFrame);
            resizeFrame = window.requestAnimationFrame(render);
        }, { passive: true });
        window.addEventListener('et:card-overlay-statechange', (event) => {
            const overlayRoot = event.detail?.root;
            if (!(overlayRoot instanceof Element) || !root.contains(overlayRoot)) return;
            // A previous dialog's close event may arrive after the next one opened.
            cardOverlayOpen = root.querySelector('[data-card-overlay][open]') !== null;
            render();
        });

        root.classList.add('is-enhanced');
        render();
    });
};

const initPromotionDisclosures = () => {
    if (typeof HTMLDialogElement === 'undefined') return;

    all('[data-promotion-disclosure]').forEach((button) => {
        const dialogId = button.getAttribute('aria-controls');
        const dialog = dialogId ? document.getElementById(dialogId) : null;
        const card = button.closest('[data-testid="homepage-promotion"]');
        const preview = card ? one('[data-promotion-preview]', card) : null;
        const nativeDetails = card ? one('[data-promotion-native-details]', card) : null;
        if (!(dialog instanceof HTMLDialogElement) || !card) return;

        const hoverCapable = window.matchMedia('(hover: hover) and (pointer: fine) and (min-width: 768px)');
        let previewTimer = 0;
        let floatingPreview = null;

        const removeFloatingPreview = ({ immediate = false } = {}) => {
            const target = floatingPreview;
            floatingPreview = null;
            card.classList.remove('is-previewing');
            if (!target) return;
            target.classList.remove('is-visible');
            if (immediate) {
                target.remove();
                return;
            }
            window.setTimeout(() => target.remove(), 220);
        };
        const hidePreview = (options) => {
            window.clearTimeout(previewTimer);
            previewTimer = 0;
            removeFloatingPreview(options);
        };
        const showFloatingPreview = () => {
            if (!preview || dialog.open || !card.matches(':hover')) return;
            removeFloatingPreview({ immediate: true });

            const clone = preview.cloneNode(true);
            clone.removeAttribute('id');
            clone.removeAttribute('data-promotion-preview');
            clone.className = 'et-promotion-hover-preview';
            clone.setAttribute('aria-hidden', 'true');
            clone.style.position = 'fixed';
            clone.style.visibility = 'hidden';
            clone.style.width = `${Math.min(320, window.innerWidth - 32)}px`;
            clone.style.left = '0';
            clone.style.top = '0';
            document.body.append(clone);

            const cardBounds = card.getBoundingClientRect();
            const previewBounds = clone.getBoundingClientRect();
            const margin = 16;
            const gap = 8;
            const clamp = (value, minimum, maximum) => Math.min(Math.max(value, minimum), maximum);
            const vertical = clamp(cardBounds.top, margin, window.innerHeight - previewBounds.height - margin);
            const horizontal = clamp(cardBounds.left, margin, window.innerWidth - previewBounds.width - margin);
            const placements = [
                { left: cardBounds.right + gap, top: vertical },
                { left: cardBounds.left - previewBounds.width - gap, top: vertical },
                { left: horizontal, top: cardBounds.top - previewBounds.height - gap },
                { left: horizontal, top: cardBounds.bottom + gap },
            ];
            const placement = placements.find(({ left, top }) => left >= margin
                && top >= margin
                && left + previewBounds.width <= window.innerWidth - margin
                && top + previewBounds.height <= window.innerHeight - margin);

            if (!placement) {
                clone.remove();
                return;
            }
            clone.style.left = `${placement.left}px`;
            clone.style.top = `${placement.top}px`;
            clone.style.visibility = '';
            floatingPreview = clone;
            card.classList.add('is-previewing');
            window.requestAnimationFrame(() => {
                if (floatingPreview === clone && !dialog.open) clone.classList.add('is-visible');
            });
        };
        const schedulePreview = () => {
            hidePreview({ immediate: true });
            if (!preview || !hoverCapable.matches || dialog.open) return;
            previewTimer = window.setTimeout(() => {
                previewTimer = 0;
                showFloatingPreview();
            }, 180);
        };
        const modal = createModalDialog(dialog, {
            closeSelector: '[data-promotion-dialog-close]',
            onOpen: () => {
                hidePreview({ immediate: true });
                button.setAttribute('aria-expanded', 'true');
            },
            onClose: () => {
                button.setAttribute('aria-expanded', 'false');
                hidePreview({ immediate: true });
            },
        });
        if (!modal) return;

        card.addEventListener('pointerenter', (event) => {
            if (!hoverCapable.matches || event.pointerType === 'touch') return;
            schedulePreview();
        });
        card.addEventListener('pointerleave', () => hidePreview());
        button.addEventListener('click', () => {
            hidePreview({ immediate: true });
            modal.open(button);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape' || (!previewTimer && !card.classList.contains('is-previewing'))) return;
            hidePreview();
        });
        hoverCapable.addEventListener('change', () => {
            hidePreview({ immediate: true });
        });
        window.addEventListener('scroll', () => hidePreview({ immediate: true }), { passive: true });
        window.addEventListener('resize', () => hidePreview({ immediate: true }), { passive: true });
        button.setAttribute('aria-expanded', 'false');
        if (nativeDetails) nativeDetails.hidden = true;
        button.hidden = false;
        hidePreview({ immediate: true });
    });
};

const initDekkhotellDialog = () => {
    if (typeof HTMLDialogElement === 'undefined') return;

    const dialog = one('[data-dekkhotell-dialog]');
    const openers = all('[data-dekkhotell-dialog-open]');
    if (!(dialog instanceof HTMLDialogElement) || openers.length === 0) return;

    const modal = createModalDialog(dialog, { closeSelector: '[data-dekkhotell-dialog-close]' });
    if (!modal) return;
    openers.forEach((button) => button.addEventListener('click', () => modal.open(button)));
};

const initHomepageVideos = () => {
    all('[data-homepage-video]').forEach((root) => {
        const video = one('[data-homepage-video-element]', root);
        const control = one('[data-homepage-video-control]', root);
        if (!(video instanceof HTMLVideoElement) || !(control instanceof HTMLButtonElement)) return;

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let visible = false;
        let userPaused = false;
        let manualPlayOverride = false;
        let cardOverlayOpen = false;
        let resumeAfterCardOverlay = false;
        let loadStarted = Boolean(video.currentSrc || video.getAttribute('src'));
        let failed = false;
        let playRequest = 0;

        const render = () => {
            const paused = video.paused;
            const label = paused ? control.dataset.playLabel : control.dataset.pauseLabel;
            control.textContent = label || '';
            control.setAttribute('aria-label', label || '');
            control.setAttribute('aria-pressed', String(paused));
        };
        const failSafe = () => {
            failed = true;
            video.pause();
            video.hidden = true;
            control.hidden = true;
            root.classList.remove('is-video-playing', 'is-video-blocked');
            root.classList.add('has-video-error');
        };
        const loadSource = () => {
            if (loadStarted || failed) return;
            const source = video.dataset.src;
            if (!source) {
                failSafe();
                return;
            }
            loadStarted = true;
            video.src = source;
            video.load();
        };
        const shouldPlay = () => visible
            && document.visibilityState === 'visible'
            && (!reducedMotion.matches || manualPlayOverride)
            && !userPaused
            && !cardOverlayOpen
            && modalScrollLockDepth === 0
            && !failed;
        const updatePlayback = () => {
            if (!shouldPlay()) {
                playRequest += 1;
                video.pause();
                root.classList.remove('is-video-playing');
                render();
                return;
            }
            loadSource();
            if (failed) return;
            const request = ++playRequest;
            const playback = video.play();
            if (playback && typeof playback.catch === 'function') {
                playback.catch(() => {
                    if (request !== playRequest) return;
                    if (video.error) {
                        failSafe();
                        return;
                    }
                    root.classList.remove('is-video-playing');
                    root.classList.add('is-video-blocked');
                    render();
                });
            }
        };
        const revealAfterFrame = () => {
            const reveal = () => {
                if (video.paused || failed) return;
                root.classList.remove('is-video-blocked');
                root.classList.add('is-video-playing');
                render();
            };
            if (typeof video.requestVideoFrameCallback === 'function') video.requestVideoFrameCallback(reveal);
            else window.requestAnimationFrame(reveal);
        };

        control.addEventListener('click', () => {
            if (video.paused) {
                userPaused = false;
                manualPlayOverride = true;
                root.classList.remove('is-video-blocked');
                updatePlayback();
            } else {
                userPaused = true;
                manualPlayOverride = false;
                video.pause();
            }
        });
        video.addEventListener('playing', revealAfterFrame);
        video.addEventListener('pause', () => {
            root.classList.remove('is-video-playing');
            render();
        });
        video.addEventListener('error', failSafe);
        reducedMotion.addEventListener('change', () => {
            manualPlayOverride = false;
            updatePlayback();
        });
        window.addEventListener('et:card-overlay-statechange', (event) => {
            const overlayRoot = event.detail?.root;
            if (!(overlayRoot instanceof Element) || !overlayRoot.contains(root)) return;
            if (event.detail?.open === true) {
                resumeAfterCardOverlay = !video.paused;
                cardOverlayOpen = true;
                updatePlayback();
                return;
            }

            cardOverlayOpen = false;
            const shouldResume = resumeAfterCardOverlay;
            resumeAfterCardOverlay = false;
            if (shouldResume) updatePlayback();
            else render();
        });
        window.addEventListener('et:modal-statechange', updatePlayback);
        document.addEventListener('visibilitychange', updatePlayback);
        if (video.error || (!loadStarted && !video.dataset.src)) {
            failSafe();
            return;
        }
        video.muted = true;
        video.loop = true;
        video.playsInline = true;
        control.hidden = false;
        render();

        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                visible = entries.some((entry) => entry.isIntersecting && entry.intersectionRatio >= 0.15);
                updatePlayback();
            }, { threshold: [0, 0.15, 0.5] });
            observer.observe(root);
        } else {
            visible = true;
            updatePlayback();
        }
    });
};

const initAdminSidebar = () => {
    const sidebar = one('[data-admin-sidebar]');
    const overlay = one('[data-admin-overlay]');
    const button = one('[data-admin-menu]');
    if (!sidebar || !overlay || !button) return;
    const mobile = window.matchMedia('(max-width: 900px)');
    const syncInertState = () => {
        sidebar.inert = mobile.matches && !sidebar.classList.contains('is-open');
    };
    const close = ({ focus = false } = {}) => {
        sidebar.classList.remove('is-open');
        overlay.classList.remove('is-open');
        setExpanded(button, false);
        document.body.style.overflow = '';
        syncInertState();
        if (focus) button.focus();
    };
    button.addEventListener('click', () => {
        const open = !sidebar.classList.contains('is-open');
        sidebar.classList.toggle('is-open', open);
        overlay.classList.toggle('is-open', open);
        setExpanded(button, open);
        document.body.style.overflow = open ? 'hidden' : '';
        syncInertState();
        if (open) one('a', sidebar)?.focus();
    });
    overlay.addEventListener('click', () => close({ focus: true }));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) close({ focus: true });
    });
    mobile.addEventListener('change', syncInertState);
    syncInertState();
};

initMobileMenu();
initStickyHeader();
initDesktopMegaMenu();
initHeaderCatalogSearch();
initFooterGroups();
initProductionFilters();
initTabs();
initBookingFlow();
initConditionalAddress();
initRequestErrorFocus();
initPromotionMediaFallbacks();
initPromotionCarousels();
initPromotionDisclosures();
initDekkhotellDialog();
initHomepageVideos();
initAdminSidebar();
