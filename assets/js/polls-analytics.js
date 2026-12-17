/* Votes over time. The other figures are rendered by PHP. */
(() => {
  const { labels = [], series = [] } = window.kosherPollAnalytics || {};
  const container = document.querySelector('.js-kosher-poll-chart');
  const legend = document.querySelector('.js-kosher-poll-legend');
  const hidden = new Set();
  const number = new Intl.NumberFormat();

  if (!container || !labels.length || !series.length) {
    return;
  }

  const svgElement = (name, attributes, parent) => {
    const element = document.createElementNS('http://www.w3.org/2000/svg', name);

    Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
    parent?.append(element);

    return element;
  };

  const htmlElement = (name, className, text = '') => {
    const element = document.createElement(name);

    element.className = className;
    element.textContent = text;

    return element;
  };

  const swatch = (color) => {
    const element = htmlElement('span', 'kp-swatch');

    element.style.background = color;

    return element;
  };

  // Round steps of whole votes: 1, 2, 5, 10, 20, 50...
  const getStep = (max) => {
    const rough = Math.max(1, max / 4);
    const power = 10 ** Math.floor(Math.log10(rough));

    return [1, 2, 5, 10].map((factor) => factor * power).find((step) => step >= rough);
  };

  const render = () => {
    const width = container.clientWidth;
    const height = container.clientHeight;

    if (!width) {
      return;
    }

    const shown = series.filter((item, index) => !hidden.has(index));
    const max = Math.max(1, ...shown.flatMap((item) => item.data));
    const step = getStep(max);
    const top = Math.ceil(max / step) * step;
    const area = { left: 12 + number.format(top).length * 7, right: width - 8, top: 10, bottom: height - 26 };
    const gap = labels.length > 1 ? (area.right - area.left) / (labels.length - 1) : 0;
    const x = (index) => (gap ? area.left + gap * index : (area.left + area.right) / 2);
    const y = (value) => area.bottom - (value / top) * (area.bottom - area.top);
    const svg = svgElement('svg', { width, height, 'aria-hidden': 'true' });

    for (let value = 0; value <= top; value += step) {
      svgElement('line', { class: 'kp-chart__grid', x1: area.left, x2: area.right, y1: y(value), y2: y(value) }, svg);
      svgElement('text', { x: area.left - 8, y: y(value) + 4, 'text-anchor': 'end' }, svg).textContent = number.format(value);
    }

    // As many dates as fit without touching.
    const labelWidth = Math.max(...labels.map((label) => label.length)) * 6.5 + 20;
    const every = gap ? Math.ceil(labelWidth / gap) : 1;

    labels.forEach((label, index) => {
      if (index % every) {
        return;
      }

      const half = labelWidth / 2 - 10;
      const anchor = x(index) - half < 0 ? 'start' : x(index) + half > width ? 'end' : 'middle';

      svgElement('text', { x: anchor === 'end' ? width : x(index), y: height - 6, 'text-anchor': anchor }, svg).textContent = label;
    });

    const marker = svgElement('line', { class: 'kp-chart__marker', y1: area.top, y2: area.bottom, visibility: 'hidden' }, svg);

    // The first series is drawn last, so it stays on top where lines meet.
    [...shown].reverse().forEach((item) => {
      const path = item.data.map((value, index) => `${index ? 'L' : 'M'}${x(index)} ${y(value)}`).join('');

      svgElement('path', { class: 'kp-chart__line', d: path, stroke: item.color }, svg);
    });

    const points = shown.map((item) => svgElement('circle', { class: 'kp-chart__point', r: 5, fill: item.color, visibility: 'hidden' }, svg));
    const tooltip = htmlElement('div', 'kp-tooltip');

    const show = (index) => {
      const visible = index === null || !shown.length ? 'hidden' : 'visible';

      marker.setAttribute('visibility', visible);
      points.forEach((point) => point.setAttribute('visibility', visible));
      tooltip.hidden = visible === 'hidden';

      if (tooltip.hidden) {
        return;
      }

      marker.setAttribute('x1', x(index));
      marker.setAttribute('x2', x(index));
      points.forEach((point, position) => {
        point.setAttribute('cx', x(index));
        point.setAttribute('cy', y(shown[position].data[index]));
      });

      tooltip.replaceChildren(htmlElement('strong', '', labels[index]), ...shown.map((item) => {
        const row = htmlElement('div', '');

        row.append(swatch(item.color), htmlElement('span', '', item.label), htmlElement('strong', '', number.format(item.data[index])));

        return row;
      }));

      const left = x(index) + 12;

      tooltip.style.left = `${Math.max(0, left + tooltip.offsetWidth > width ? x(index) - tooltip.offsetWidth - 12 : left)}px`;
    };

    container.replaceChildren(svg, tooltip);
    container.onpointermove = container.onpointerdown = (event) => {
      const position = event.clientX - container.getBoundingClientRect().left;

      show(gap ? Math.min(labels.length - 1, Math.max(0, Math.round((position - area.left) / gap))) : 0);
    };
    container.onpointerleave = () => show(null);

    // One period has no line to draw.
    if (gap) {
      show(null);
    } else {
      show(0);
      container.onpointerleave = null;
    }
  };

  if (series.length > 1) {
    series.forEach((item, index) => {
      const button = document.createElement('button');

      button.type = 'button';
      button.title = item.label;
      button.setAttribute('aria-pressed', 'true');
      button.append(swatch(item.color), htmlElement('span', '', item.label));
      button.addEventListener('click', () => {
        if (!hidden.delete(index)) {
          hidden.add(index);
        }

        button.setAttribute('aria-pressed', String(!hidden.has(index)));
        render();
      });
      legend.append(button);
    });
  }

  new ResizeObserver(render).observe(container);
})();
