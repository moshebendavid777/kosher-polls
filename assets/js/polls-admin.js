(function () {
  const config = window.kosherPollAdmin || {};
  const messages = config.messages || {};
  const find = (selector) => document.querySelector(selector);
  const answersField = find('.js-kosher-poll-answers');

  if (!answersField) {
    return;
  }

  /* WordPress' title field, publish controls and other boxes move into the editor. */

  const move = (element, slot) => {
    if (element && slot) {
      slot.append(element);
    }
  };
  const titleField = document.getElementById('title');
  const titleHadFocus = titleField && (document.activeElement === titleField || document.activeElement === document.body) && !titleField.value;

  move(document.getElementById('titlediv'), find('.js-kosher-poll-title-slot'));
  move(document.getElementById('misc-publishing-actions'), find('.js-kosher-poll-publish-slot'));
  move(document.getElementById('delete-action'), find('.js-kosher-poll-trash-slot'));

  if (titleField) {
    titleField.placeholder = document.getElementById('title-prompt-text')?.textContent.trim() || '';
  }

  if (titleHadFocus) {
    titleField.focus();
  }

  document.querySelectorAll('#poststuff .postbox:not(#submitdiv, #slugdiv, .hide-if-js)').forEach((box) => {
    // "None" here is the choice under Screen Options.
    if (window.getComputedStyle(box).display === 'none') {
      return;
    }

    const fold = document.createElement('details');
    const summary = document.createElement('summary');
    const title = document.createElement('strong');

    title.textContent = box.querySelector('.hndle')?.textContent.trim() || '';
    summary.append(title);
    fold.className = 'kp-fold';
    box.classList.remove('closed');
    fold.append(summary, box);
    find('.js-kosher-poll-extras').append(fold);
  });

  const postId = document.getElementById('post_ID')?.value || '';
  const descriptionField = find('.js-kosher-poll-description');
  const startField = find('.js-kosher-poll-start');
  const contextType = find('.js-kosher-poll-context-type');
  const contextWrap = find('.js-kosher-poll-context-search-wrap');
  const contextInput = find('.js-kosher-poll-context-search');
  const contextHidden = find('.js-kosher-poll-context-post-id');
  const contextResults = find('.js-kosher-poll-search-results');
  const contextSelection = find('.js-kosher-poll-selection');
  const countLabel = find('.js-kosher-poll-count');
  const notesList = find('.js-kosher-poll-notes');
  const stage = find('.js-kosher-poll-stage');
  const frame = find('.js-kosher-poll-frame');
  const previewError = find('.js-kosher-poll-preview-error');
  const heading = find('.js-kosher-poll-heading');
  const stateLabel = find('.js-kosher-poll-state');
  const deviceButtons = document.querySelectorAll('.js-kosher-poll-device');
  // The poll is 384px wide in its widest layout, plus a little air.
  const CARD_VIEW = 412;
  let isDirty = false;
  let isSaving = false;
  let searchTimer = null;
  let copyTimer = null;

  const escapeHtml = (value) => String(value || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

  const getAnswerCount = () => answersField.value
    .split(/\r\n|\r|\n/)
    .filter((line) => line.replace(/\u200B/g, '').trim() !== '').length;

  const setState = (text, isProblem = false) => {
    stateLabel.textContent = text;
    stateLabel.classList.toggle('is-problem', isProblem);
  };

  /* Preview: the server renders the real card, the iframe shows it at a real screen width. */

  let frameWidth = 1280;
  let previewTimer = null;
  let previewRequest = null;
  let previewHtml = '';
  let resultsVisible = false;

  const getFrameRoot = () => {
    try {
      return frame?.contentDocument?.getElementById('kosher-poll-preview') || null;
    } catch (error) {
      return null;
    }
  };

  const sizeFrame = () => {
    const root = getFrameRoot();

    if (!root) {
      return;
    }

    const view = Math.min(CARD_VIEW, frameWidth);
    const scale = Math.min(1, stage.clientWidth / view);

    frame.style.width = `${frameWidth}px`;
    const height = Math.ceil(root.getBoundingClientRect().height);
    frame.style.height = `${height}px`;
    frame.style.marginBottom = `${-height * (1 - scale)}px`;
    frame.style.marginLeft = `${(stage.clientWidth - frameWidth * scale) / 2}px`;
    frame.style.transform = `scale(${scale})`;
  };

  const syncPreviewResults = () => {
    const card = getFrameRoot()?.querySelector('.kosher-poll-card');
    const toggle = card?.querySelector('.js-kosher-poll-show-results');

    if (toggle) {
      card.classList.toggle('is-results-hidden', !resultsVisible);
      toggle.textContent = resultsVisible ? toggle.dataset.hideLabel : toggle.dataset.showLabel;
    }

    sizeFrame();
  };

  const showPreview = () => {
    const root = getFrameRoot();

    if (root && previewHtml) {
      root.innerHTML = previewHtml;
      syncPreviewResults();
    }
  };

  const initFrame = () => {
    const root = getFrameRoot();

    if (!root || root.dataset.ready) {
      return;
    }

    root.dataset.ready = 'true';

    // The page has no scripts, so nothing here can vote. Only the look of a choice is copied.
    root.addEventListener('click', (event) => {
      if (event.target.closest('a')) {
        event.preventDefault();
      }

      if (event.target.closest('.js-kosher-poll-show-results')) {
        resultsVisible = !resultsVisible;
        syncPreviewResults();
      }
    });
    root.addEventListener('submit', (event) => event.preventDefault());
    root.addEventListener('change', (event) => {
      root.querySelectorAll('.kosher-poll-option').forEach((option) => {
        option.classList.toggle('is-selected', option.contains(event.target));
      });
    });

    new frame.contentWindow.ResizeObserver(sizeFrame).observe(root);
    showPreview();
  };

  const loadPreview = async () => {
    previewRequest?.abort();
    previewRequest = new AbortController();

    const request = previewRequest;
    const isChecked = (selector) => (find(selector)?.checked ? '1' : '');

    try {
      const response = await fetch(config.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        signal: request.signal,
        body: new URLSearchParams({
          action: 'kosher_preview_poll',
          nonce: config.nonce || '',
          poll_id: postId,
          title: titleField?.value || '',
          answers: answersField.value,
          description: descriptionField?.value || '',
          start: startField?.value || '',
          voting: document.getElementById('kosher-poll-voting')?.value || '',
          context_type: contextType?.value || '',
          context_post_id: contextHidden?.value || '',
          hide_results_on_load: isChecked('.js-kosher-poll-hide-results'),
          hide_meta_left: isChecked('.js-kosher-poll-hide-meta'),
          clear_descriptions: isChecked('.js-kosher-poll-clear-descriptions'),
        }),
      });
      const result = await response.json();

      if (!result.success) {
        throw new Error('Preview failed');
      }

      previewHtml = result.data.html;
      previewError.hidden = true;
      notesList.innerHTML = result.data.notes.map((note) => `<li>${escapeHtml(note)}</li>`).join('');
      notesList.hidden = !result.data.notes.length;
      showPreview();
    } catch (error) {
      if (!request.signal.aborted) {
        previewError.hidden = false;
      }
    }
  };

  const updatePreview = () => {
    const count = getAnswerCount();

    countLabel.textContent = count === 1 ? messages.oneAnswer : messages.answers.replace('%d', count);

    window.clearTimeout(previewTimer);
    previewTimer = window.setTimeout(loadPreview, 150);
  };

  frame?.addEventListener('load', initFrame);

  if (frame?.contentDocument?.readyState === 'complete') {
    initFrame();
  }

  new ResizeObserver(sizeFrame).observe(stage);

  deviceButtons.forEach((button) => {
    button.addEventListener('click', () => {
      frameWidth = parseInt(button.dataset.width, 10);
      deviceButtons.forEach((item) => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
      sizeFrame();
    });
  });

  [titleField, answersField, descriptionField, startField].forEach((field) => field?.addEventListener('input', updatePreview));
  ['.js-kosher-poll-hide-results', '.js-kosher-poll-hide-meta', '.js-kosher-poll-clear-descriptions', '#kosher-poll-voting'].forEach((selector) => {
    find(selector)?.addEventListener('change', updatePreview);
  });

  // Enter would save the poll half finished. Go to the answers instead.
  titleField?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.isComposing) {
      event.preventDefault();
      answersField.focus();
    }
  });

  /* Save buttons: they press WordPress' own buttons, so permissions and scheduling still apply. */

  const publishButton = document.getElementById('publish');
  const draftButton = document.getElementById('save-post');
  const addAnotherField = find('.js-kosher-poll-add-another');
  const barPublish = find('.js-kosher-poll-publish');
  const barAnother = find('.js-kosher-poll-publish-another');
  const barDraft = find('.js-kosher-poll-save-draft');

  const syncButtons = () => {
    const label = publishButton?.value || '';

    barPublish.hidden = !label;
    barAnother.hidden = !label;
    barPublish.textContent = label;
    barAnother.textContent = messages.addAnother.replace('%s', label);
    // WordPress hides its own button when the status is set to Published.
    barDraft.hidden = !draftButton || draftButton.style.display === 'none';
    barDraft.textContent = draftButton?.value || '';
  };

  const showError = (message, field) => {
    setState(message, true);
    field?.classList.add('is-missing');
    field?.focus();
  };

  // WordPress greys out its buttons during an autosave and then ignores clicks. The server still
  // checks everything, so turn the button back on.
  const press = (button, addAnother = '') => {
    addAnotherField.value = addAnother;
    button.classList.remove('disabled');
    button.disabled = false;
    button.click();
  };

  // Runs before WordPress' own handler, for its Publish button and ours.
  document.addEventListener('click', (event) => {
    if (!publishButton || event.target !== publishButton || config.isPublished) {
      return;
    }

    const hasQuestion = (titleField?.value || '').trim() !== '';

    if (hasQuestion && getAnswerCount() >= 2) {
      return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    addAnotherField.value = '';
    showError(hasQuestion ? messages.missingAnswers : messages.missingQuestion, hasQuestion ? answersField : titleField);
  }, true);

  barPublish.addEventListener('click', () => press(publishButton));
  barAnother.addEventListener('click', () => press(publishButton, '1'));
  barDraft.addEventListener('click', () => press(draftButton));

  // The publish box renames its buttons when the status or the date changes.
  find('.kp-publishing').addEventListener('click', () => window.setTimeout(syncButtons, 0));
  syncButtons();

  const markUnsaved = () => {
    isDirty = true;
    setState(messages.unsaved);
  };

  const handleEdit = (event) => {
    event.target.classList.remove('is-missing');

    // Preview size and the search box are not part of the poll.
    if (event.target.name) {
      markUnsaved();
    }
  };

  find('.kp-editor').addEventListener('input', handleEdit);
  find('.kp-editor').addEventListener('change', handleEdit);

  titleField?.addEventListener('input', () => {
    heading.textContent = titleField.value.trim() || messages.newPoll;
  });

  document.getElementById('post').addEventListener('submit', () => {
    isSaving = true;
    setState(messages.saving);
    [barPublish, barAnother, barDraft].forEach((button) => {
      button.disabled = true;
    });
  });

  window.addEventListener('beforeunload', (event) => {
    if (isDirty && !isSaving) {
      event.preventDefault();
    }
  });

  /* Shortcode and voter lists. */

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
    document.querySelectorAll('.js-kosher-poll-voters').forEach((group) => {
      const items = Array.from(group.querySelectorAll('.js-kosher-poll-voter-item'));
      const prevButton = group.querySelector('.js-kosher-poll-voters-prev');
      const nextButton = group.querySelector('.js-kosher-poll-voters-next');
      const status = group.querySelector('.js-kosher-poll-voters-status');
      const pageSize = Math.max(1, parseInt(group.dataset.pageSize || '20', 10) || 20);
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

      if (!prevButton || items.length <= pageSize) {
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

  find('.js-kosher-copy-poll-shortcode')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    const label = button.dataset.label || button.textContent;

    try {
      if (await copyText(button.dataset.copyValue)) {
        button.dataset.label = label;
        button.textContent = button.dataset.copied;
        window.clearTimeout(copyTimer);
        copyTimer = window.setTimeout(() => {
          button.textContent = label;
        }, 2000);
      }
    } catch (error) {
      // The shortcode is visible, so it can be selected by hand.
    }
  });

  /* Linked content. */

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
      <span><strong>${escapeHtml(item.title || '')}</strong> <small>${escapeHtml(item.status || '')}</small></span>
      <button type="button" class="kp-link js-kosher-poll-clear-context">${escapeHtml(messages.clear)}</button>
    `;
    hideContextResults();
    markUnsaved();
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
    }

    hideContextResults();
    markUnsaved();
    updatePreview();
  };

  const renderContextResults = (items) => {
    if (!contextResults) {
      return;
    }

    if (!items.length) {
      contextResults.hidden = false;
      contextResults.innerHTML = `<div class="kp-empty">${messages.noResults}</div>`;
      return;
    }

    contextResults.hidden = false;
    contextResults.innerHTML = items.map((item) => `
      <button type="button" class="js-kosher-poll-search-item" data-post-id="${escapeHtml(item.id)}" data-post-title="${escapeHtml(item.title)}" data-post-status="${escapeHtml(item.status)}">
        <strong>${escapeHtml(item.title)}</strong>
        <small>${escapeHtml(item.status)}</small>
      </button>
    `).join('');
  };

  contextResults?.addEventListener('click', (event) => {
    const button = event.target.closest('.js-kosher-poll-search-item');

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

  document.addEventListener('click', (event) => {
    if (!contextWrap || contextWrap.contains(event.target)) {
      return;
    }

    hideContextResults();
  });

  initVoterPagination();
  updateContextVisibility();
}());
