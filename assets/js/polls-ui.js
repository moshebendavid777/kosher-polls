/* Shared by the poll editor and the poll analytics. */
jQuery(() => {
  const messages = window.kosherPollUi || {};

  // What concerns the poll stays visible. Messages of the site and its plugins fold into one line,
  // as in the recipe editor. WordPress has moved all notices under the page heading by now.
  const keep = '#message, .hidden, .error, .notice-error, .notice-alt, .kosher-poll-notice';
  const notices = Array.from(document.querySelectorAll('.wrap > :is(.notice, .updated, .update-nag)'))
    .filter((notice) => !notice.matches(keep) && notice.offsetHeight > 0);

  if (!document.querySelector('.kp') || !notices.length) {
    return;
  }

  const fold = document.createElement('details');
  const summary = document.createElement('summary');
  const list = document.createElement('div');

  fold.className = 'kp-notices';
  summary.textContent = notices.length === 1 ? messages.oneMessage : messages.messages.replace('%d', notices.length);
  notices[0].before(fold);
  list.append(...notices);
  fold.append(summary, list);
});
