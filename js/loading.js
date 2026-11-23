(() => {
    const pageLoader = document.getElementById('pita-page-loader');
    const navigationProgress = document.getElementById('pita-navigation-progress');
    const navigationStatus = document.getElementById('pita-navigation-status');
    const actionLoader = document.getElementById('pita-action-loader');
    const actionMessage = document.getElementById('pita-action-message');
    const actionNote = document.getElementById('pita-action-note');
    const actionStages = actionLoader ? Array.from(actionLoader.querySelectorAll('.pita-loading-stages li')) : [];
    const actionProgress = actionLoader?.querySelector('.pita-loading-progress-track');
    const pageLoadStartedAt = performance.now();
    const scheduleStages = [
        'Checking classes and available times…',
        'Matching instructors and rooms…',
        'Checking the schedule for conflicts…',
        'Preparing your draft schedule…'
    ];
    let scheduleStageTimer = 0;
    let scheduleSlowTimer = 0;

    const showScheduleStage = (stageIndex) => {
        const stage = Math.min(stageIndex, scheduleStages.length - 1);
        actionStages.forEach((item, index) => {
            item.classList.toggle('is-complete', index < stage);
            item.classList.toggle('is-current', index === stage);
        });
        if (actionMessage) {
            actionMessage.classList.remove('is-changing');
            actionMessage.textContent = scheduleStages[stage];
            void actionMessage.offsetWidth;
            actionMessage.classList.add('is-changing');
        }
        if (actionProgress) actionProgress.setAttribute('aria-valuetext', scheduleStages[stage].replace('…', ''));
    };

    const resetScheduleStages = () => {
        window.clearInterval(scheduleStageTimer);
        window.clearTimeout(scheduleSlowTimer);
        scheduleStageTimer = 0;
        scheduleSlowTimer = 0;
        actionStages.forEach((item, index) => {
            item.classList.toggle('is-complete', false);
            item.classList.toggle('is-current', index === 0);
        });
        if (actionMessage) {
            actionMessage.classList.remove('is-changing');
            actionMessage.textContent = 'Working…';
        }
        if (actionNote) {
            actionNote.textContent = '';
            actionNote.hidden = true;
        }
        if (actionProgress) actionProgress.setAttribute('aria-valuetext', 'In progress');
    };

    const startScheduleStages = () => {
        resetScheduleStages();
        let stageIndex = 0;
        showScheduleStage(stageIndex);
        scheduleStageTimer = window.setInterval(() => {
            if (stageIndex >= scheduleStages.length - 1) {
                window.clearInterval(scheduleStageTimer);
                scheduleStageTimer = 0;
                return;
            }
            showScheduleStage(++stageIndex);
        }, 2400);
        scheduleSlowTimer = window.setTimeout(() => {
            window.clearInterval(scheduleStageTimer);
            scheduleStageTimer = 0;
            if (actionMessage) actionMessage.textContent = 'Still working on your schedule…';
            if (actionNote) {
                actionNote.textContent = 'This is taking longer than usual. Keep this page open; the result will appear when the server responds. Retrying can create a duplicate draft.';
                actionNote.hidden = false;
            }
            if (actionProgress) actionProgress.setAttribute('aria-valuetext', 'Still working on the schedule');
        }, 30000);
    };

    const setActionBackgroundInert = (inert) => {
        if (!actionLoader || !document.body) return;
        const exempt = new Set([pageLoader, actionLoader, navigationProgress, navigationStatus]);
        Array.from(document.body.children).forEach((element) => {
            if (exempt.has(element)) return;
            if (inert) {
                if (element.dataset.pitaWasInert === undefined) {
                    element.dataset.pitaWasInert = String(element.inert);
                }
                element.inert = true;
            } else if (element.dataset.pitaWasInert !== undefined) {
                element.inert = element.dataset.pitaWasInert === 'true';
                delete element.dataset.pitaWasInert;
            }
        });
    };

    if (pageLoader) {
        let pageLoaderHidden = false;
        const hidePageLoader = () => {
            if (pageLoaderHidden) return;
            pageLoaderHidden = true;
            pageLoader.setAttribute('aria-busy', 'false');
            pageLoader.hidden = true;
        };
        const hideAfterLoad = () => {
            const visibleFor = performance.now() - pageLoadStartedAt;
            window.setTimeout(hidePageLoader, Math.max(0, 300 - visibleFor));
        };

        window.addEventListener('load', hideAfterLoad, { once: true });
        window.setTimeout(hidePageLoader, 10000);
    }

    let navigationMessageTimer = 0;
    const showNavigationProgress = (destination) => {
        if (navigationProgress) {
            navigationProgress.classList.remove('is-complete');
            navigationProgress.classList.add('is-active');
        }
        if (navigationStatus) navigationStatus.textContent = 'Opening ' + destination + '.';

        window.clearTimeout(navigationMessageTimer);
        navigationMessageTimer = window.setTimeout(() => {
            if (navigationStatus) {
                navigationStatus.textContent = 'First visits can take up to a minute while the service starts.';
                navigationStatus.classList.add('is-visible');
            }
        }, 2500);
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || link.target === '_blank' || link.hasAttribute('download')) return;
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        let destination;
        try {
            destination = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }
        if (destination.origin !== window.location.origin || destination.href === window.location.href) return;
        if (destination.pathname === window.location.pathname && destination.search === window.location.search) return;

        showNavigationProgress(link.textContent.trim() || 'the next page');
    });

    window.addEventListener('pageshow', () => {
        window.clearTimeout(navigationMessageTimer);
        if (navigationProgress) {
            navigationProgress.classList.remove('is-active', 'is-complete');
        }
        if (navigationStatus) {
            navigationStatus.textContent = '';
            navigationStatus.classList.remove('is-visible');
        }
        document.querySelectorAll('form[data-pita-submitting="true"]').forEach((form) => {
            form.removeAttribute('aria-busy');
            delete form.dataset.pitaSubmitting;
            form.querySelectorAll('[data-pita-loading="true"]').forEach((control) => {
                const originalLabel = control.querySelector('.pita-loading-original');
                if (originalLabel) {
                    while (originalLabel.firstChild) control.insertBefore(originalLabel.firstChild, originalLabel);
                    originalLabel.remove();
                }
                control.querySelector('.pita-loading-button-state')?.remove();
                if (control instanceof HTMLInputElement && control.dataset.pitaOriginalValue !== undefined) {
                    control.value = control.dataset.pitaOriginalValue;
                }
                control.disabled = control.dataset.pitaWasDisabled === 'true';
                if (control.dataset.pitaOriginalAriaLabel !== undefined) {
                    control.setAttribute('aria-label', control.dataset.pitaOriginalAriaLabel);
                } else if (control.dataset.pitaHadAriaLabel === 'false') {
                    control.removeAttribute('aria-label');
                }
                control.removeAttribute('aria-busy');
                delete control.dataset.pitaLoading;
                delete control.dataset.pitaWasDisabled;
                delete control.dataset.pitaOriginalValue;
                delete control.dataset.pitaOriginalAriaLabel;
                delete control.dataset.pitaHadAriaLabel;
            });
            form.querySelectorAll('[data-pita-submitter-value="true"]').forEach((input) => input.remove());
        });
        if (actionLoader) {
            actionLoader.hidden = true;
            actionLoader.setAttribute('aria-busy', 'false');
            setActionBackgroundInert(false);
            resetScheduleStages();
        }
    });

    const setSubmitterLoading = (submitter, form) => {
        if (!submitter || submitter.dataset.pitaLoading === 'true') return;

        submitter.dataset.pitaWasDisabled = String(submitter.disabled);
        submitter.dataset.pitaHadAriaLabel = String(submitter.hasAttribute('aria-label'));
        if (submitter.hasAttribute('aria-label')) {
            submitter.dataset.pitaOriginalAriaLabel = submitter.getAttribute('aria-label') || '';
        }
        if (submitter instanceof HTMLInputElement) submitter.dataset.pitaOriginalValue = submitter.value;

        if (submitter.name) {
            const hiddenValue = document.createElement('input');
            hiddenValue.type = 'hidden';
            hiddenValue.name = submitter.name;
            hiddenValue.value = submitter.value || '';
            hiddenValue.dataset.pitaSubmitterValue = 'true';
            form.append(hiddenValue);
        }

        const loadingLabel = submitter.dataset.loadingLabel || 'Working…';
        if (submitter instanceof HTMLButtonElement) {
            const originalLabel = document.createElement('span');
            originalLabel.className = 'pita-loading-original';
            originalLabel.hidden = true;
            while (submitter.firstChild) originalLabel.append(submitter.firstChild);

            const loadingState = document.createElement('span');
            loadingState.className = 'pita-loading-button-state';
            loadingState.setAttribute('aria-hidden', 'true');

            const spinner = document.createElement('span');
            spinner.className = 'pita-loading-spinner pita-loading-spinner--small';
            spinner.setAttribute('aria-hidden', 'true');

            const label = document.createElement('span');
            label.textContent = loadingLabel;
            loadingState.append(spinner, label);
            submitter.append(originalLabel, loadingState);
            submitter.setAttribute('aria-label', loadingLabel);
        } else if (submitter instanceof HTMLInputElement) {
            submitter.value = loadingLabel;
            submitter.setAttribute('aria-label', loadingLabel);
        }

        submitter.dataset.pitaLoading = 'true';
        submitter.setAttribute('aria-busy', 'true');
        submitter.disabled = true;
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.pitaSubmitting === 'true') {
            event.preventDefault();
            return;
        }

        const submitters = Array.from(form.querySelectorAll('button, input[type="submit"], input[type="image"]'))
            .filter((control) => control instanceof HTMLButtonElement
                ? control.type === 'submit'
                : true);
        const submitter = event.submitter || submitters[0] || null;

        // Let existing AJAX handlers cancel normally; only decorate real navigations.
        queueMicrotask(() => {
            if (event.defaultPrevented || !form.isConnected) return;
            form.dataset.pitaSubmitting = 'true';
            form.setAttribute('aria-busy', 'true');

            if (submitter) setSubmitterLoading(submitter, form);
            submitters.forEach((control) => {
                if (control !== submitter) {
                    control.dataset.pitaWasDisabled = String(control.disabled);
                    control.dataset.pitaLoading = 'true';
                    control.dataset.pitaHadAriaLabel = String(control.hasAttribute('aria-label'));
                    if (control.hasAttribute('aria-label')) {
                        control.dataset.pitaOriginalAriaLabel = control.getAttribute('aria-label') || '';
                    }
                    control.disabled = true;
                }
            });

            if (form.matches('[data-loading-action="schedule"]') && actionLoader) {
                actionLoader.hidden = false;
                actionLoader.setAttribute('aria-busy', 'true');
                setActionBackgroundInert(true);
                startScheduleStages();
                actionLoader.focus();
            }
        });
    });
})();
