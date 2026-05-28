(function () {
  const config = window.KosherPollsPluginConfig || window.kosherPolls || {};
  const getAjaxUrl = () => config.ajaxUrl || `${window.location.origin}/wp-admin/admin-ajax.php`;
  const debugEntries = [];

  window.KosherPollsDebug = debugEntries;

  const debug = (event, details = {}) => {
    const entry = {
      time: new Date().toISOString(),
      event,
      details,
    };

    debugEntries.push(entry);
  };

  debug('script_loaded', {
    readyState: document.readyState,
    ajaxUrl: getAjaxUrl(),
    hasNonce: !!config.nonce,
    configKeys: Object.keys(config),
  });

  const formatNumber = (value) => new Intl.NumberFormat().format(value || 0);
  const canCardVote = (card) => card.dataset.canVote === 'true';
  const areResultsVisible = (card) => card.dataset.resultsVisible === 'true';

  const syncResultsVisibility = (card) => {
    const shouldHideOnLoad = card.dataset.hideResultsOnLoad === 'true';
    const visible = !shouldHideOnLoad || areResultsVisible(card);

    card.classList.toggle('is-results-hidden', !visible);
    card.querySelectorAll('.js-kosher-poll-show-results').forEach((button) => {
      button.hidden = !shouldHideOnLoad;
      button.setAttribute('aria-expanded', visible ? 'true' : 'false');
      button.textContent = visible
        ? (button.dataset.hideLabel || 'Hide results')
        : (button.dataset.showLabel || 'See results');
    });
  };

  const toggleResults = (card) => {
    card.dataset.resultsVisible = areResultsVisible(card) ? 'false' : 'true';
    syncResultsVisibility(card);

    debug('results_toggled', {
      pollId: card.dataset.pollId || '',
      resultsVisible: card.dataset.resultsVisible || '',
    });
  };

  const parseJsonResponse = (raw) => {
    if (!raw) {
      return null;
    }

    try {
      return JSON.parse(raw);
    } catch (error) {
      const jsonStart = raw.indexOf('{');

      if (jsonStart > -1) {
        try {
          return JSON.parse(raw.slice(jsonStart));
        } catch (innerError) {
          return null;
        }
      }
    }

    return null;
  };

  const animateValue = (element, target) => {
    if (!element) {
      return;
    }

    const start = parseInt(element.textContent.replace(/[^\d]/g, ''), 10) || 0;
    const duration = 650;
    const startedAt = performance.now();

    const tick = (now) => {
      const progress = Math.min(1, (now - startedAt) / duration);
      const eased = 1 - Math.pow(1 - progress, 3);
      element.textContent = formatNumber(Math.round(start + ((target - start) * eased)));

      if (progress < 1) {
        window.requestAnimationFrame(tick);
      }
    };

    window.requestAnimationFrame(tick);
  };

  const createAvatarMarkup = (voter) => (
    voter.avatar ? `<img src="${voter.avatar}" alt="${voter.name}" loading="lazy" />` : ''
  );

  const syncSelection = (card) => {
    const checked = card.querySelector('input[type="radio"]:checked');
    const canVote = canCardVote(card);

    card.querySelectorAll('.kosher-poll-option').forEach((option) => {
      const isSelected = !!checked && option.dataset.optionId === checked.value;
      option.classList.toggle('is-selected', isSelected);
      option.dataset.isUserVote = isSelected ? 'true' : 'false';

      const status = option.querySelector('.js-kosher-poll-user-status');
      if (status) {
        status.hidden = !isSelected || card.dataset.hasVoted !== 'true';
      }
    });

    debug('sync_selection', {
      pollId: card.dataset.pollId || '',
      canVote,
      hasVoted: card.dataset.hasVoted || '',
      userVote: card.dataset.userVote || '',
      checked: checked?.value || '',
    });
  };

  const applyPayload = (card, payload, message) => {
    debug('apply_payload', {
      pollId: card.dataset.pollId || '',
      successMessage: message || '',
      payload,
    });

    card.dataset.canVote = payload.canVote ? 'true' : 'false';
    card.dataset.cannotVoteReason = payload.cannotVoteReason || '';
    card.dataset.userVote = payload.userVote || '';
    card.dataset.hasVoted = payload.hasVoted ? 'true' : 'false';
    card.dataset.hideResultsOnLoad = payload.hideResultsOnLoad ? 'true' : 'false';

    if (!payload.hideResultsOnLoad) {
      card.dataset.resultsVisible = 'true';
    } else if (!card.dataset.resultsVisible) {
      card.dataset.resultsVisible = 'false';
    }

    card.classList.toggle('has-voted', !!payload.hasVoted);
    syncResultsVisibility(card);

    card.querySelectorAll('.kosher-poll-card__empty').forEach((node) => {
      node.hidden = !!payload.canVote;
    });

    const total = card.querySelector('.js-kosher-poll-total');
    animateValue(total, payload.totalVotes || 0);

    const messageNode = card.querySelector('.js-kosher-poll-message');
    if (messageNode) {
      messageNode.textContent = message || config.messages?.updated || config.messages?.success || 'Your vote is saved.';
    }

    payload.options.forEach((optionData) => {
      const option = card.querySelector(`.kosher-poll-option[data-option-id="${optionData.id}"]`);

      if (!option) {
        return;
      }

      const input = option.querySelector('input[type="radio"]');
      if (input) {
        input.checked = !!optionData.isUserVote;
        input.disabled = !payload.canVote;
      }

      option.classList.toggle('is-selected', !!optionData.isUserVote);
      option.dataset.isUserVote = optionData.isUserVote ? 'true' : 'false';

      const status = option.querySelector('.js-kosher-poll-user-status');
      if (status) {
        status.hidden = !optionData.isUserVote;
      }

      const percentNode = option.querySelector('.js-kosher-poll-percent');
      if (percentNode) {
        percentNode.textContent = `${optionData.percent}%`;
      }

      const countLabel = option.querySelector('.js-kosher-poll-count-label');
      if (countLabel) {
        countLabel.textContent = optionData.countLabel || `${formatNumber(optionData.count || 0)} votes`;
      }

      const bar = option.querySelector('.js-kosher-poll-bar');
      if (bar) {
        bar.style.width = `${optionData.percent}%`;
      }

      const avatars = option.querySelector('.kosher-poll-option__avatars');
      if (avatars) {
        avatars.innerHTML = (optionData.avatarStack || []).map(createAvatarMarkup).join('');
      }
    });

    syncSelection(card);
  };

  const refreshPollState = async (card) => {
    const pollId = card.dataset.pollId || '';

    if (!pollId) {
      debug('refresh_skipped_missing_poll_id');
      return;
    }

    const body = new URLSearchParams({
      action: 'kosher_get_poll_payload',
      poll_id: pollId,
    });

    debug('refresh_start', {
      pollId,
      ajaxUrl: getAjaxUrl(),
      body: body.toString(),
      currentCanVote: card.dataset.canVote || '',
    });

    try {
      const response = await fetch(getAjaxUrl(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        },
        body: body.toString(),
      });

      const raw = await response.text();
      const parsed = parseJsonResponse(raw);

      debug('refresh_response', {
        pollId,
        status: response.status,
        ok: response.ok,
        parsed,
        rawPreview: raw.slice(0, 500),
      });

      if (!parsed?.success || !parsed.data?.payload) {
        return null;
      }

      if (parsed.data.voteNonce) {
        config.nonce = parsed.data.voteNonce;
      }

      applyPayload(card, parsed.data.payload, parsed.data.payload.canVote && !parsed.data.payload.hasVoted ? 'Please select one' : undefined);
      return parsed.data.payload;
    } catch (error) {
      debug('refresh_error', {
        pollId,
        message: error?.message || String(error),
      });
    }

    return null;
  };

  const submitVote = async (card, optionValue) => {
    const body = new URLSearchParams({
      action: 'kosher_submit_poll_vote',
      nonce: config.nonce || '',
      poll_id: card.dataset.pollId || '',
      poll_option: optionValue,
    });

    debug('ajax_start', {
      pollId: card.dataset.pollId || '',
      optionValue,
      ajaxUrl: getAjaxUrl(),
      body: body.toString(),
      hasNonce: !!config.nonce,
    });

    const response = await fetch(getAjaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
      },
      body: body.toString(),
    });

    const raw = await response.text();
    const parsed = parseJsonResponse(raw);

    debug('ajax_response', {
      pollId: card.dataset.pollId || '',
      status: response.status,
      ok: response.ok,
      parsed,
      rawPreview: raw.slice(0, 500),
    });

    if (parsed) {
      return parsed;
    }

    return {
      success: false,
      data: {
        message: config.messages?.error || 'Something went wrong while saving your vote.',
        status: response.status || 500,
        raw,
      },
    };
  };

  const revealCards = (cards) => {
    debug('reveal_cards', {
      count: cards.length,
      hasIntersectionObserver: 'IntersectionObserver' in window,
    });

    if (!('IntersectionObserver' in window)) {
      cards.forEach((card) => {
        card.classList.add('is-visible');
        card.classList.remove('is-awaiting-reveal');
      });
      return;
    }

    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          entry.target.classList.remove('is-awaiting-reveal');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.2 });

    cards.forEach((card) => {
      card.classList.add('is-awaiting-reveal');
      observer.observe(card);
    });
  };

  const bindPollCards = (root = document) => {
    const cards = root.querySelectorAll('.kosher-polls-plugin.kosher-poll-card:not([data-kosher-polls-bound="true"])');

    debug('bind_poll_cards_scan', {
      root: root === document ? 'document' : root.nodeName,
      count: cards.length,
    });

    if (!cards.length) {
      return;
    }

    cards.forEach((card) => {
      card.dataset.kosherPollsBound = 'true';

      const form = card.querySelector('.js-kosher-poll-form');
      let isSavingChange = false;

      debug('card_bound', {
        pollId: card.dataset.pollId || '',
        canVote: card.dataset.canVote || '',
        hasVoted: card.dataset.hasVoted || '',
        userVote: card.dataset.userVote || '',
        hasForm: !!form,
        optionCount: card.querySelectorAll('input[type="radio"]').length,
      });

      syncSelection(card);
      syncResultsVisibility(card);

      card.querySelectorAll('.js-kosher-poll-show-results').forEach((button) => {
        button.addEventListener('click', () => {
          toggleResults(card);
        });
      });

      card.querySelectorAll('.kosher-poll-option').forEach((option) => {
        option.addEventListener('click', async (event) => {
          debug('option_click', {
            pollId: card.dataset.pollId || '',
            optionId: option.dataset.optionId || '',
            target: event.target?.tagName || '',
            canVote: card.dataset.canVote || '',
            cannotVoteReason: card.dataset.cannotVoteReason || '',
            hasVoted: card.dataset.hasVoted || '',
            inputDisabled: !!option.querySelector('input[type="radio"]')?.disabled,
          });

          if (canCardVote(card)) {
            return;
          }

          const payload = await refreshPollState(card);

          debug('option_click_refresh_result', {
            pollId: card.dataset.pollId || '',
            optionId: option.dataset.optionId || '',
            canVote: payload?.canVote || false,
            cannotVoteReason: payload?.cannotVoteReason || card.dataset.cannotVoteReason || '',
            isLoggedInPayload: payload ? payload.cannotVoteReason !== 'not_logged_in' : null,
          });

          if (!payload?.canVote) {
            return;
          }

          const input = option.querySelector('input[type="radio"]');

          if (!input) {
            return;
          }

          input.disabled = false;
          input.checked = true;
          input.dispatchEvent(new Event('change', { bubbles: true }));
        });
      });

      card.querySelectorAll('input[type="radio"]').forEach((input) => {
        input.addEventListener('change', async () => {
          debug('radio_change', {
            pollId: card.dataset.pollId || '',
            value: input.value,
            checked: input.checked,
            canVote: card.dataset.canVote || '',
            hasVoted: card.dataset.hasVoted || '',
            disabled: input.disabled,
            isSavingChange,
          });

          syncSelection(card);

          if (!canCardVote(card) || isSavingChange || !form) {
            debug('radio_change_no_autosave', {
              pollId: card.dataset.pollId || '',
              reason: !canCardVote(card) ? 'cannot_vote' : (isSavingChange ? 'already_saving' : 'missing_form'),
            });
            return;
          }

          const checked = form.querySelector('input[type="radio"]:checked');
          const message = card.querySelector('.js-kosher-poll-message');
          const previousVote = card.dataset.userVote || '';

          if (!checked || checked.value === previousVote) {
            debug('autosave_skipped', {
              pollId: card.dataset.pollId || '',
              checked: checked?.value || '',
              previousVote,
            });
            return;
          }

          isSavingChange = true;
          let didApplyPayload = false;

          if (message) {
            message.textContent = config.messages?.loading || 'Saving your vote...';
          }

          card.querySelectorAll('input[type="radio"]').forEach((field) => {
            field.disabled = true;
          });

          try {
            const result = await submitVote(card, checked.value);

            if (result.success && result.data?.payload) {
              applyPayload(card, result.data.payload, result.data.message || config.messages?.updated);
              didApplyPayload = true;
              return;
            }

            if (result.data?.payload) {
              applyPayload(card, result.data.payload, result.data.message || config.messages?.error);
              didApplyPayload = true;
            } else if (message) {
              message.textContent = result.data?.message || config.messages?.error || 'Something went wrong while saving your vote.';
            }
          } catch (error) {
            debug('autosave_error', {
              pollId: card.dataset.pollId || '',
              message: error?.message || String(error),
            });

            if (message) {
              message.textContent = config.messages?.error || 'Something went wrong while saving your vote.';
            }
          } finally {
            if (!didApplyPayload) {
              card.querySelectorAll('input[type="radio"]').forEach((field) => {
                field.disabled = !canCardVote(card);
              });
              syncSelection(card);
            }

            isSavingChange = false;
          }
        });
      });

      if (!form) {
        debug('card_missing_form', {
          pollId: card.dataset.pollId || '',
        });
        return;
      }

      form.addEventListener('submit', (event) => {
        event.preventDefault();

        debug('form_submit', {
          pollId: card.dataset.pollId || '',
          checked: form.querySelector('input[type="radio"]:checked')?.value || '',
          canVote: card.dataset.canVote || '',
          hasVoted: card.dataset.hasVoted || '',
          note: 'submit_prevented_option_change_saves_vote',
        });
      });

      refreshPollState(card);
    });

    revealCards(Array.from(cards));
  };

  const boot = () => bindPollCards(document);

  if (document.readyState === 'loading') {
    debug('waiting_for_domcontentloaded');
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }

  if ('MutationObserver' in window) {
    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (node.nodeType !== 1) {
            return;
          }

          if (node.matches?.('.kosher-polls-plugin.kosher-poll-card')) {
            debug('mutation_card_added', {
              nodeName: node.nodeName,
            });
            bindPollCards(node.parentNode || document);
            return;
          }

          if (node.querySelector?.('.kosher-polls-plugin.kosher-poll-card')) {
            debug('mutation_card_container_added', {
              nodeName: node.nodeName,
            });
            bindPollCards(node);
          }
        });
      });
    });

    const observeBody = () => {
      if (document.body) {
        debug('mutation_observer_started');
        observer.observe(document.body, { childList: true, subtree: true });
      }
    };

    if (document.body) {
      observeBody();
    } else {
      document.addEventListener('DOMContentLoaded', observeBody, { once: true });
    }
  }
})();
