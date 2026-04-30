(function ($) {
  const config = window.kosherPollAdmin || {};
  const optionsField = document.getElementById('kosher-poll-options-field');
  const optionsList = document.querySelector('.js-kosher-poll-options-list');
  const addButton = document.querySelector('.js-kosher-add-poll-option');
  const templateButtons = document.querySelectorAll('.js-kosher-poll-template');
  const template = window.wp && window.wp.template ? window.wp.template('kosher-poll-option-row') : null;
  const contextType = document.querySelector('.js-kosher-poll-context-type');
  const contextWrap = document.querySelector('.js-kosher-poll-context-search-wrap');
  const contextInput = document.querySelector('.js-kosher-poll-context-search');
  const contextHidden = document.querySelector('.js-kosher-poll-context-post-id');
  const contextResults = document.querySelector('.js-kosher-poll-search-results');
  const contextSelection = document.querySelector('.js-kosher-poll-selection');
  const descriptionField = document.querySelector('.js-kosher-poll-description');
  const titleField = document.getElementById('title');
  const previewTitle = document.querySelector('.js-kosher-poll-preview-title');
  const previewDescription = document.querySelector('.js-kosher-poll-preview-description');
  const previewContext = document.querySelector('.js-kosher-poll-preview-context');
  const previewOptions = document.querySelector('.js-kosher-poll-preview-options');
  const previewStart = document.querySelector('.js-kosher-poll-preview-start');
  const previewEnd = document.querySelector('.js-kosher-poll-preview-end');
  const previewState = document.querySelectorAll('.js-kosher-poll-preview-state');
  const previewTotal = document.querySelectorAll('.js-kosher-poll-preview-total');
  const previewOptionCount = document.querySelector('.js-kosher-poll-preview-option-count');
  const healthScores = document.querySelectorAll('.js-kosher-poll-health-score');
  const healthMeter = document.querySelector('.js-kosher-poll-health-meter');
  const healthSummary = document.querySelector('.js-kosher-poll-health-summary');
  const optionsCheck = document.querySelector('.js-kosher-poll-check-options');
  const titleCheck = document.querySelector('.js-kosher-poll-check-title');
  const descriptionCheck = document.querySelector('.js-kosher-poll-check-description');
  const contextCheck = document.querySelector('.js-kosher-poll-check-context');
  const startField = document.querySelector('.js-kosher-poll-start');
  const endField = document.querySelector('.js-kosher-poll-end');
  const copyShortcodeButton = document.querySelector('.js-kosher-copy-poll-shortcode');
  const copyShortcodeAlert = document.querySelector('.js-kosher-poll-copy-alert');
  const tourButton = document.querySelector('.js-kosher-start-poll-tour');
  const tourSteps = Array.isArray(config?.tour?.steps) ? config.tour.steps : [];
  let searchTimer = null;
  let copyAlertTimer = null;
  let activeTour = null;
  let options = [];
  let seed = Date.now();

  if (!optionsField || !optionsList || !template) {
    return;
  }

  const messages = {
    untitledPoll: config?.messages?.untitledPoll || 'Untitled poll question',
    emptyDescription: config?.messages?.emptyDescription || 'Add supporting copy so voters understand what the poll is asking.',
    noLinkedContent: config?.messages?.noLinkedContent || 'No linked content yet',
    emptyOption: config?.messages?.emptyOption || 'Untitled option',
    readyState: config?.messages?.readyState || 'Ready to launch',
    draftState: config?.messages?.draftState || 'Needs more setup',
    noResults: config?.messages?.noResults || 'No matching content found.',
    noStart: config?.messages?.noStart || 'Publish when ready',
    noEnd: config?.messages?.noEnd || 'No end date yet',
    healthReady: config?.messages?.healthReady || 'The poll is ready for publishing and analytics tracking.',
    healthNeedsWork: config?.messages?.healthNeedsWork || 'A few details still need polishing before this poll feels complete.',
    replaceTemplate: config?.messages?.replaceTemplate || 'Replace the current options with this quick start set?',
  };

  const escapeHtml = (value) => String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

  const createOptionId = () => `option-${seed++}`;

  const showCopyAlert = () => {
    if (!copyShortcodeAlert) {
      return;
    }

    copyShortcodeAlert.hidden = false;
    copyShortcodeAlert.classList.add('is-visible');

    window.clearTimeout(copyAlertTimer);
    copyAlertTimer = window.setTimeout(() => {
      copyShortcodeAlert.classList.remove('is-visible');
      copyShortcodeAlert.hidden = true;
    }, 2200);
  };

  const copyText = async (value) => {
    if (!value) {
      return false;
    }

    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(value);
      return true;
    }

    const textarea = document.createElement('textarea');
    textarea.value = value;
    textarea.setAttribute('readonly', 'readonly');
    textarea.style.position = 'fixed';
    textarea.style.top = '-9999px';
    document.body.appendChild(textarea);
    textarea.select();
    const copied = document.execCommand('copy');
    textarea.remove();

    return copied;
  };

  const initVoterPagination = () => {
    document.querySelectorAll('.kosher-poll-voters-admin__group').forEach((group) => {
      const list = group.querySelector('.js-kosher-poll-voters-list');
      const items = Array.from(group.querySelectorAll('.js-kosher-poll-voter-item'));
      const pagination = group.querySelector('.js-kosher-poll-voters-pagination');
      const prevButton = group.querySelector('.js-kosher-poll-voters-prev');
      const nextButton = group.querySelector('.js-kosher-poll-voters-next');
      const status = group.querySelector('.js-kosher-poll-voters-status');
      const pageSize = Math.max(1, parseInt(list?.dataset.pageSize || '20', 10) || 20);
      let currentPage = 1;
      const totalPages = Math.max(1, Math.ceil(items.length / pageSize));

      const renderPage = () => {
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;

        items.forEach((item, index) => {
          item.hidden = index < start || index >= end;
        });

        if (status) {
          status.textContent = `Page ${currentPage} of ${totalPages}`;
        }

        if (prevButton) {
          prevButton.disabled = currentPage <= 1;
        }

        if (nextButton) {
          nextButton.disabled = currentPage >= totalPages;
        }
      };

      if (!pagination || items.length <= pageSize) {
        items.forEach((item) => {
          item.hidden = false;
        });
        return;
      }

      prevButton?.addEventListener('click', () => {
        currentPage = Math.max(1, currentPage - 1);
        renderPage();
      });

      nextButton?.addEventListener('click', () => {
        currentPage = Math.min(totalPages, currentPage + 1);
        renderPage();
      });

      renderPage();
    });
  };

  const markTourSeen = () => {
    if (!config?.ajaxUrl || !config?.nonce) {
      return;
    }

    const body = new URLSearchParams({
      action: 'kosher_mark_poll_tour_seen',
      nonce: config.nonce,
    });

    fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
      },
      body,
    }).catch(() => {});
  };

  const getValidTourSteps = () => tourSteps
    .map((step) => ({
      ...step,
      element: document.querySelector(step.selector || ''),
    }))
    .filter((step) => step.element);

  const positionTour = () => {
    if (!activeTour) {
      return;
    }

    const step = activeTour.steps[activeTour.index];

    if (!step?.element) {
      return;
    }

    const clamp = (value, min, max) => Math.min(Math.max(value, min), max);
    const rect = step.element.getBoundingClientRect();
    const margin = 10;
    const gap = 18;
    const viewportPadding = 18;
    const cardRect = activeTour.card.getBoundingClientRect();
    const spaces = {
      right: window.innerWidth - rect.right,
      left: rect.left,
      bottom: window.innerHeight - rect.bottom,
      top: rect.top,
    };
    const placements = [
      {
        name: 'right',
        fits: spaces.right >= cardRect.width + gap + viewportPadding,
        left: rect.right + gap,
        top: rect.top + (rect.height - cardRect.height) / 2,
      },
      {
        name: 'left',
        fits: spaces.left >= cardRect.width + gap + viewportPadding,
        left: rect.left - cardRect.width - gap,
        top: rect.top + (rect.height - cardRect.height) / 2,
      },
      {
        name: 'bottom',
        fits: spaces.bottom >= cardRect.height + gap + viewportPadding,
        left: rect.left + (rect.width - cardRect.width) / 2,
        top: rect.bottom + gap,
      },
      {
        name: 'top',
        fits: spaces.top >= cardRect.height + gap + viewportPadding,
        left: rect.left + (rect.width - cardRect.width) / 2,
        top: rect.top - cardRect.height - gap,
      },
    ];
    const fallback = placements
      .map((placement) => ({
        ...placement,
        score: spaces[placement.name],
      }))
      .sort((a, b) => b.score - a.score)[0];
    const placement = placements.find((item) => item.fits) || fallback;
    const cardLeft = clamp(placement.left, viewportPadding, window.innerWidth - cardRect.width - viewportPadding);
    const cardTop = clamp(placement.top, viewportPadding, window.innerHeight - cardRect.height - viewportPadding);

    activeTour.spotlight.style.width = `${Math.max(44, rect.width + margin * 2)}px`;
    activeTour.spotlight.style.height = `${Math.max(44, rect.height + margin * 2)}px`;
    activeTour.spotlight.style.transform = `translate(${Math.max(8, rect.left - margin)}px, ${Math.max(8, rect.top - margin)}px)`;
    activeTour.card.dataset.placement = placement.name;
    activeTour.card.style.transform = `translate(${cardLeft}px, ${cardTop}px)`;
  };

  const renderTourStep = () => {
    if (!activeTour) {
      return;
    }

    const step = activeTour.steps[activeTour.index];
    const isLast = activeTour.index >= activeTour.steps.length - 1;

    step.element.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' });

    activeTour.card.querySelector('.js-kosher-poll-tour-eyebrow').textContent = step.eyebrow || '';
    activeTour.card.querySelector('.js-kosher-poll-tour-title').textContent = step.title || '';
    activeTour.card.querySelector('.js-kosher-poll-tour-body').textContent = step.body || '';
    activeTour.card.querySelector('.js-kosher-poll-tour-count').textContent = `${activeTour.index + 1} / ${activeTour.steps.length}`;
    activeTour.card.querySelector('.js-kosher-poll-tour-prev').disabled = activeTour.index === 0;
    activeTour.card.querySelector('.js-kosher-poll-tour-next').textContent = isLast ? 'Finish' : 'Next';

    window.requestAnimationFrame(positionTour);
    window.setTimeout(positionTour, 260);
  };

  const closeTour = (completed = false) => {
    if (!activeTour) {
      return;
    }

    window.removeEventListener('resize', positionTour);
    window.removeEventListener('scroll', positionTour, true);
    activeTour.root.remove();
    activeTour = null;

    if (completed) {
      markTourSeen();
    }
  };

  const startTour = ({ automatic = false } = {}) => {
    const steps = getValidTourSteps();

    if (!steps.length) {
      return;
    }

    closeTour(false);

    const root = document.createElement('div');
    root.className = 'kosher-poll-tour';
    root.innerHTML = `
      <div class="kosher-poll-tour__shade"></div>
      <div class="kosher-poll-tour__spotlight"></div>
      <section class="kosher-poll-tour__card" role="dialog" aria-modal="true" aria-live="polite" aria-label="Poll guide tour">
        <button type="button" class="kosher-poll-tour__close js-kosher-poll-tour-close" aria-label="Close guide tour">×</button>
        <span class="kosher-poll-tour__eyebrow js-kosher-poll-tour-eyebrow"></span>
        <h3 class="js-kosher-poll-tour-title"></h3>
        <p class="js-kosher-poll-tour-body"></p>
        <div class="kosher-poll-tour__footer">
          <span class="js-kosher-poll-tour-count"></span>
          <div class="kosher-poll-tour__actions">
            <button type="button" class="button kosher-poll-admin__button js-kosher-poll-tour-prev">Previous</button>
            <button type="button" class="button button-primary kosher-poll-admin__button kosher-poll-admin__button--primary js-kosher-poll-tour-next">Next</button>
          </div>
        </div>
      </section>
    `;

    document.body.appendChild(root);

    activeTour = {
      root,
      card: root.querySelector('.kosher-poll-tour__card'),
      spotlight: root.querySelector('.kosher-poll-tour__spotlight'),
      steps,
      index: 0,
      automatic,
    };

    root.querySelector('.js-kosher-poll-tour-close')?.addEventListener('click', () => closeTour(false));
    root.querySelector('.js-kosher-poll-tour-prev')?.addEventListener('click', () => {
      activeTour.index = Math.max(0, activeTour.index - 1);
      renderTourStep();
    });
    root.querySelector('.js-kosher-poll-tour-next')?.addEventListener('click', () => {
      if (activeTour.index >= activeTour.steps.length - 1) {
        closeTour(true);
        return;
      }

      activeTour.index += 1;
      renderTourStep();
    });

    window.addEventListener('resize', positionTour);
    window.addEventListener('scroll', positionTour, true);

    renderTourStep();
  };

  const formatDateTime = (value, emptyLabel) => {
    if (!value) {
      return emptyLabel;
    }

    const normalized = value.includes('T') ? value : value.replace(' ', 'T');
    const parsed = new Date(normalized);

    if (Number.isNaN(parsed.getTime())) {
      return emptyLabel;
    }

    return new Intl.DateTimeFormat(undefined, {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
    }).format(parsed);
  };

  const ensureOptionIdentity = (option) => ({
    id: option?.id || createOptionId(),
    label: option?.label || '',
    description: option?.description || '',
  });

  try {
    options = JSON.parse(optionsField.value || '[]');
  } catch (error) {
    options = [];
  }

  options = Array.isArray(options) ? options.map(ensureOptionIdentity) : [];

  const getOptionStats = (option) => {
    const stats = config?.optionStats?.[option.id] || {};
    const count = parseInt(stats.count || '0', 10) || 0;
    const percent = parseInt(stats.percent || '0', 10) || 0;

    return {
      count,
      percent,
      countLabel: stats.countLabel || `${count} votes`,
    };
  };

  const syncOptionsField = () => {
    optionsField.value = JSON.stringify(options);
  };

  const getSelectionData = () => {
    if (!contextSelection || contextSelection.hidden) {
      return null;
    }

    const title = contextSelection.querySelector('strong')?.textContent?.trim() || '';
    const meta = contextSelection.querySelector('small')?.textContent?.trim() || '';

    if (!title) {
      return null;
    }

    return { title, meta };
  };

  const updateChecklist = () => {
    const hasEnoughOptions = options.length >= 2;
    const hasTitle = (titleField?.value || '').trim().length > 0;
    const hasDescription = (descriptionField?.value || '').trim().length > 0;
    const hasContext = !contextType || contextType.value === 'custom' || !!contextHidden?.value;

    if (optionsCheck) {
      optionsCheck.classList.toggle('is-complete', hasEnoughOptions);
    }

    if (titleCheck) {
      titleCheck.classList.toggle('is-complete', hasTitle);
    }

    if (descriptionCheck) {
      descriptionCheck.classList.toggle('is-complete', hasDescription);
    }

    if (contextCheck) {
      contextCheck.classList.toggle('is-complete', hasContext);
    }
  };

  const updateHealth = () => {
    const checks = [
      (titleField?.value || '').trim().length > 0,
      options.length >= 2,
      (descriptionField?.value || '').trim().length > 0,
      !contextType || contextType.value === 'custom' || !!contextHidden?.value,
    ];
    const score = Math.round((checks.filter(Boolean).length / checks.length) * 100);

    healthScores.forEach((element) => {
      element.textContent = new Intl.NumberFormat().format(score);
    });

    if (healthMeter) {
      healthMeter.style.width = `${score}%`;
    }

    if (healthSummary) {
      healthSummary.textContent = score >= 100 ? messages.healthReady : messages.healthNeedsWork;
    }
  };

  const updatePreview = () => {
    const title = (titleField?.value || '').trim() || messages.untitledPoll;
    const description = (descriptionField?.value || '').trim() || messages.emptyDescription;
    const selection = getSelectionData();
    const isReady = options.length >= 2 && (titleField?.value || '').trim().length > 0;

    if (previewTitle) {
      previewTitle.textContent = title;
    }

    if (previewDescription) {
      previewDescription.textContent = description;
    }

    if (previewContext) {
      previewContext.textContent = selection?.title || messages.noLinkedContent;
    }

    if (previewStart) {
      previewStart.textContent = formatDateTime(startField?.value || '', messages.noStart);
    }

    if (previewEnd) {
      previewEnd.textContent = formatDateTime(endField?.value || '', messages.noEnd);
    }

    previewState.forEach((element) => {
      element.textContent = isReady ? messages.readyState : messages.draftState;
    });

    previewTotal.forEach((element) => {
      element.textContent = new Intl.NumberFormat().format(parseInt(config?.totalVotes || '0', 10) || 0);
    });

    if (previewOptionCount) {
      previewOptionCount.textContent = new Intl.NumberFormat().format(options.length);
    }

    if (!previewOptions) {
      updateChecklist();
      return;
    }

    previewOptions.innerHTML = options.length
      ? options.map((option) => {
          const stats = getOptionStats(option);

          return `
            <div class="kosher-poll-admin__preview-option">
              <div class="kosher-poll-admin__preview-option-head">
                <strong>${escapeHtml(option.label || messages.emptyOption)}</strong>
                <span>${stats.percent}%</span>
              </div>
              ${option.description ? `<p>${escapeHtml(option.description)}</p>` : ''}
              <div class="kosher-poll-admin__preview-option-bar"><span style="width:${stats.percent}%"></span></div>
              <small>${escapeHtml(stats.countLabel)}</small>
            </div>
          `;
        }).join('')
      : `<div class="kosher-poll-admin__preview-empty">Add options to see the frontend flow come to life.</div>`;

    updateChecklist();
    updateHealth();
  };

  const initSortable = () => {
    if (typeof $.fn.sortable !== 'function') {
      return;
    }

    const $list = $(optionsList);

    if ($list.hasClass('ui-sortable')) {
      $list.sortable('destroy');
    }

    if (!options.length) {
      return;
    }

    $list.sortable({
      axis: 'y',
      handle: '.kosher-poll-admin__drag',
      cancel: 'input, textarea, select, button:not(.kosher-poll-admin__drag)',
      placeholder: 'kosher-poll-admin__option-placeholder',
      forcePlaceholderSize: true,
      tolerance: 'pointer',
      distance: 6,
      helper(event, item) {
        const $clone = item.clone();
        $clone.width(item.outerWidth());
        return $clone;
      },
      start(event, ui) {
        optionsList.classList.add('is-sorting');
        ui.placeholder.height(ui.item.outerHeight());
        ui.item.addClass('is-dragging');
      },
      stop(event, ui) {
        optionsList.classList.remove('is-sorting');
        ui.item.removeClass('is-dragging');
        const orderedIds = Array.from(optionsList.querySelectorAll('.kosher-poll-admin__option'))
          .map((row) => row.dataset.optionId || '');

        options = orderedIds
          .map((id) => options.find((option) => option.id === id))
          .filter(Boolean);

        renderOptions();
        updatePreview();
      },
    });
  };

  const moveOption = (index, direction) => {
    const nextIndex = index + direction;

    if (index < 0 || nextIndex < 0 || nextIndex >= options.length || !options[index]) {
      return;
    }

    const [movedOption] = options.splice(index, 1);
    options.splice(nextIndex, 0, movedOption);
    renderOptions();

    const nextField = optionsList.querySelectorAll('.js-kosher-poll-option-label')[nextIndex];
    nextField?.focus();
  };

  const renderOptions = () => {
    optionsList.innerHTML = options.length
      ? options.map((option, index) => {
          const item = ensureOptionIdentity(option);
          const stats = getOptionStats(item);

          return template({
            index,
            id: item.id,
            order: index + 1,
            label: item.label || '',
            description: item.description || '',
            votesLabel: stats.countLabel,
            percent: stats.percent,
          });
        }).join('')
      : '<div class="kosher-poll-admin__empty">Add at least two answer choices to make the poll live-ready.</div>';

    syncOptionsField();
    initSortable();
    updatePreview();
  };

  const updateOptionFromDom = (row) => {
    const index = parseInt(row.dataset.optionIndex || '-1', 10);

    if (index < 0 || !options[index]) {
      return;
    }

    options[index] = {
      id: options[index].id || createOptionId(),
      label: (row.querySelector('.js-kosher-poll-option-label')?.value || '').trim(),
      description: (row.querySelector('.js-kosher-poll-option-description')?.value || '').trim(),
    };

    syncOptionsField();
    updatePreview();
  };

  const hideContextResults = () => {
    if (contextResults) {
      contextResults.hidden = true;
      contextResults.innerHTML = '';
    }
  };

  const updateContextVisibility = () => {
    const isCustom = !contextType || contextType.value === 'custom';

    if (contextWrap) {
      contextWrap.hidden = isCustom;
    }

    if (isCustom && contextHidden) {
      contextHidden.value = '';
    }

    if (isCustom && contextSelection) {
      contextSelection.hidden = true;
    }

    updatePreview();
  };

  const setContextSelection = (item) => {
    if (!contextHidden || !contextInput || !contextSelection) {
      return;
    }

    contextHidden.value = item.id || '';
    contextInput.value = item.title || '';
    contextSelection.hidden = false;
    contextSelection.innerHTML = `
      <div class="kosher-poll-admin__selection-copy">
        <strong>${escapeHtml(item.title || '')}</strong>
        <small>${escapeHtml(item.status || '')}</small>
      </div>
      <button type="button" class="button-link js-kosher-poll-clear-context">Clear</button>
    `;
    hideContextResults();
    updatePreview();
  };

  const clearContextSelection = () => {
    if (contextHidden) {
      contextHidden.value = '';
    }

    if (contextInput) {
      contextInput.value = '';
    }

    if (contextSelection) {
      contextSelection.hidden = true;
      contextSelection.innerHTML = `
        <div class="kosher-poll-admin__selection-copy"></div>
        <button type="button" class="button-link js-kosher-poll-clear-context">Clear</button>
      `;
    }

    hideContextResults();
    updatePreview();
  };

  const applyTemplate = (templateKey) => {
    const templateOptions = Array.isArray(config?.templates?.[templateKey]) ? config.templates[templateKey] : [];

    if (!templateOptions.length) {
      return;
    }

    const hasMeaningfulOptions = options.some((option) => (option.label || '').trim().length || (option.description || '').trim().length);

    if (hasMeaningfulOptions && !window.confirm(messages.replaceTemplate)) {
      return;
    }

    options = templateOptions.map((option) => ({
      id: createOptionId(),
      label: option.label || '',
      description: option.description || '',
    }));

    renderOptions();

    const firstField = optionsList.querySelector('.kosher-poll-admin__option:first-child .js-kosher-poll-option-label');
    firstField?.focus();
  };

  const renderContextResults = (items) => {
    if (!contextResults) {
      return;
    }

    if (!items.length) {
      contextResults.hidden = false;
      contextResults.innerHTML = `<div class="kosher-poll-admin__search-empty">${messages.noResults}</div>`;
      return;
    }

    contextResults.hidden = false;
    contextResults.innerHTML = items.map((item) => `
      <button type="button" class="kosher-poll-admin__search-item" data-post-id="${escapeHtml(item.id)}" data-post-title="${escapeHtml(item.title)}" data-post-status="${escapeHtml(item.status)}">
        <strong>${escapeHtml(item.title)}</strong>
        <small>${escapeHtml(item.status)}</small>
      </button>
    `).join('');
  };

  optionsList.addEventListener('input', (event) => {
    const row = event.target.closest('.kosher-poll-admin__option');

    if (!row) {
      return;
    }

    updateOptionFromDom(row);
  });

  optionsList.addEventListener('click', (event) => {
    const duplicateButton = event.target.closest('.js-kosher-duplicate-poll-option');
    const removeButton = event.target.closest('.js-kosher-remove-poll-option');
    const moveUpButton = event.target.closest('.js-kosher-move-poll-option-up');
    const moveDownButton = event.target.closest('.js-kosher-move-poll-option-down');

    if (moveUpButton || moveDownButton) {
      const row = event.target.closest('.kosher-poll-admin__option');
      const index = row ? parseInt(row.dataset.optionIndex || '-1', 10) : -1;

      moveOption(index, moveUpButton ? -1 : 1);
      return;
    }

    if (duplicateButton) {
      const row = duplicateButton.closest('.kosher-poll-admin__option');
      const index = row ? parseInt(row.dataset.optionIndex || '-1', 10) : -1;

      if (index < 0 || !options[index]) {
        return;
      }

      options.splice(index + 1, 0, {
        id: createOptionId(),
        label: options[index].label || '',
        description: options[index].description || '',
      });
      renderOptions();

      const duplicateField = optionsList.querySelectorAll('.js-kosher-poll-option-label')[index + 1];
      duplicateField?.focus();
      return;
    }

    if (!removeButton) {
      return;
    }

    const row = removeButton.closest('.kosher-poll-admin__option');
    const index = row ? parseInt(row.dataset.optionIndex || '-1', 10) : -1;

    if (index < 0) {
      return;
    }

    options.splice(index, 1);
    renderOptions();
  });

  addButton?.addEventListener('click', () => {
    options.push({
      id: createOptionId(),
      label: '',
      description: '',
    });

    renderOptions();

    const lastField = optionsList.querySelector('.kosher-poll-admin__option:last-child .js-kosher-poll-option-label');
    lastField?.focus();
  });

  templateButtons.forEach((button) => {
    button.addEventListener('click', () => {
      applyTemplate(button.dataset.template || '');
    });
  });

  contextResults?.addEventListener('click', (event) => {
    const button = event.target.closest('.kosher-poll-admin__search-item');

    if (!button) {
      return;
    }

    setContextSelection({
      id: button.dataset.postId,
      title: button.dataset.postTitle,
      status: button.dataset.postStatus,
    });
  });

  contextWrap?.addEventListener('click', (event) => {
    if (!event.target.closest('.js-kosher-poll-clear-context')) {
      return;
    }

    clearContextSelection();
  });

  contextType?.addEventListener('change', () => {
    updateContextVisibility();
    hideContextResults();
  });

  contextInput?.addEventListener('input', () => {
    if (!contextType || !contextInput || !contextHidden) {
      return;
    }

    contextHidden.value = '';

    if (contextSelection) {
      contextSelection.hidden = true;
    }

    updatePreview();

    const search = contextInput.value.trim();

    window.clearTimeout(searchTimer);

    if (search.length < 2) {
      hideContextResults();
      return;
    }

    searchTimer = window.setTimeout(async () => {
      const params = new URLSearchParams({
        action: 'kosher_search_poll_context_posts',
        nonce: config?.nonce || '',
        post_type: contextType.value,
        search,
      });

      try {
        const response = await fetch(`${config.ajaxUrl}?${params.toString()}`, {
          credentials: 'same-origin',
        });
        const result = await response.json();

        if (result.success) {
          renderContextResults(result.data || []);
        }
      } catch (error) {
        hideContextResults();
      }
    }, 180);
  });

  descriptionField?.addEventListener('input', updatePreview);
  titleField?.addEventListener('input', updatePreview);
  startField?.addEventListener('input', updatePreview);
  endField?.addEventListener('input', updatePreview);

  copyShortcodeButton?.addEventListener('click', async () => {
    const value = copyShortcodeButton.dataset.copyValue || document.querySelector('.js-kosher-poll-shortcode-value')?.textContent?.trim() || '';

    try {
      const copied = await copyText(value);

      if (copied) {
        showCopyAlert();
      }
    } catch (error) {
      // Clipboard access can be blocked in older browsers; the fallback above covers most cases.
    }
  });

  tourButton?.addEventListener('click', () => {
    startTour();
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeTour(false);
    }
  });

  document.addEventListener('click', (event) => {
    if (!contextWrap || contextWrap.contains(event.target)) {
      return;
    }

    hideContextResults();
  });

  renderOptions();
  initVoterPagination();
  updateContextVisibility();
  updatePreview();

  if (config?.tour?.autoStart) {
    window.setTimeout(() => startTour({ automatic: true }), 700);
  }
})(jQuery);
