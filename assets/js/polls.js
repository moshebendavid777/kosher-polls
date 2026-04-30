(function () {
  const config = window.KosherPollsPluginConfig || window.kosherPolls || {};
  const cards = document.querySelectorAll('.kosher-polls-plugin.kosher-poll-card:not([data-kosher-polls-bound="true"])');

  if (!cards.length) {
    return;
  }

  const formatNumber = (value) => new Intl.NumberFormat().format(value || 0);
  const canCardVote = (card) => card.dataset.canVote === 'true';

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
    const submit = card.querySelector('.js-kosher-poll-submit');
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

    if (submit) {
      const label = submit.querySelector('span');

      if (label) {
        label.textContent = 'Submit Vote';
      }

      submit.hidden = !canVote || card.dataset.hasVoted === 'true';
      submit.disabled = !canVote || !checked;
    }
  };

  const applyPayload = (card, payload, message) => {
    card.dataset.canVote = payload.canVote ? 'true' : 'false';
    card.dataset.userVote = payload.userVote || '';
    card.dataset.hasVoted = payload.hasVoted ? 'true' : 'false';
    card.classList.toggle('has-voted', !!payload.hasVoted);

    const total = card.querySelector('.js-kosher-poll-total');
    animateValue(total, payload.totalVotes || 0);

    const messageNode = card.querySelector('.js-kosher-poll-message');
    if (messageNode) {
      messageNode.textContent = message || config.messages?.updated || config.messages?.success || 'Your vote is saved.';
    }

    const submit = card.querySelector('.js-kosher-poll-submit');
    if (submit) {
      submit.classList.remove('is-loading');
      submit.hidden = !payload.canVote || payload.hasVoted;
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

  const submitVote = async (card, optionValue) => {
    const body = new URLSearchParams({
      action: 'kosher_submit_poll_vote',
      nonce: config.nonce || '',
      poll_id: card.dataset.pollId || '',
      poll_option: optionValue,
    });

    const response = await fetch(config.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
      },
      body: body.toString(),
    });

    const raw = await response.text();
    const parsed = parseJsonResponse(raw);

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

  const revealCards = () => {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.2 });

    cards.forEach((card) => observer.observe(card));
  };

  cards.forEach((card) => {
    card.dataset.kosherPollsBound = 'true';

    const form = card.querySelector('.js-kosher-poll-form');
    let isSavingChange = false;

    syncSelection(card);

    card.querySelectorAll('input[type="radio"]').forEach((input) => {
      input.addEventListener('change', async () => {
        syncSelection(card);

        if (card.dataset.hasVoted !== 'true' || isSavingChange || !form) {
          return;
        }

        const checked = form.querySelector('input[type="radio"]:checked');
        const message = card.querySelector('.js-kosher-poll-message');
        const previousVote = card.dataset.userVote || '';

        if (!checked || checked.value === previousVote) {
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
      return;
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();

      const checked = form.querySelector('input[type="radio"]:checked');
      const submit = form.querySelector('.js-kosher-poll-submit');
      const message = card.querySelector('.js-kosher-poll-message');

      if (!checked || !submit || submit.disabled) {
        return;
      }

      submit.disabled = true;
      submit.classList.add('is-loading');

      if (message) {
        message.textContent = config.messages?.loading || 'Saving your vote...';
      }

      try {
        const result = await submitVote(card, checked.value);

        if (result.success && result.data?.payload) {
          applyPayload(card, result.data.payload, result.data.message);
          return;
        }

        if (result.data?.payload) {
          applyPayload(card, result.data.payload, result.data.message || config.messages?.error);
        } else if (message) {
          message.textContent = result.data?.message || config.messages?.error || 'Something went wrong while saving your vote.';
        }
      } catch (error) {
        if (message) {
          message.textContent = config.messages?.error || 'Something went wrong while saving your vote.';
        }
      } finally {
        submit.classList.remove('is-loading');
        syncSelection(card);
      }
    });
  });

  revealCards();
})();
