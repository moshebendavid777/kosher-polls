(function () {
  const dashboard = window.kosherPollAnalyticsDashboard;
  const hiddenTimelineDatasets = new Set();

  if (!dashboard) {
    return;
  }

  const formatNumber = (value) => new Intl.NumberFormat().format(value || 0);

  const renderEmptyState = (container, message) => {
    if (!container) {
      return;
    }

    container.innerHTML = `<div class="kosher-analytics-empty">${message}</div>`;
  };

  const animateCounters = () => {
    document.querySelectorAll('.js-kosher-poll-analytics-counter').forEach((element) => {
      const target = parseInt(element.dataset.target || '0', 10) || 0;
      const duration = 900;
      const start = performance.now();

      const tick = (timestamp) => {
        const progress = Math.min(1, (timestamp - start) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        element.textContent = formatNumber(Math.round(target * eased));

        if (progress < 1) {
          window.requestAnimationFrame(tick);
        }
      };

      window.requestAnimationFrame(tick);
    });
  };

  const createSvg = (width, height) => {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('role', 'img');
    return svg;
  };

  const renderLegend = () => {
    const legend = document.getElementById('kosher-poll-analytics-legend');

    if (!legend || !dashboard.timeline || !dashboard.timeline.datasets) {
      return;
    }

    legend.innerHTML = '';

    dashboard.timeline.datasets.forEach((dataset, index) => {
      const item = document.createElement('button');
      item.type = 'button';
      item.className = 'kosher-analytics-legend__item';
      item.classList.toggle('is-inactive', hiddenTimelineDatasets.has(index));
      item.setAttribute('aria-pressed', hiddenTimelineDatasets.has(index) ? 'false' : 'true');

      const swatch = document.createElement('span');
      swatch.className = 'kosher-analytics-legend__swatch';
      swatch.style.background = dataset.color || '#7A147A';

      const label = document.createElement('span');
      label.textContent = dataset.label;

      item.appendChild(swatch);
      item.appendChild(label);
      item.addEventListener('click', () => {
        if (hiddenTimelineDatasets.has(index)) {
          hiddenTimelineDatasets.delete(index);
        } else {
          hiddenTimelineDatasets.add(index);
        }

        renderLegend();
        renderTimelineChart();
      });
      legend.appendChild(item);
    });
  };

  const renderTimelineChart = () => {
    const container = document.getElementById('kosher-poll-analytics-timeline-chart');

    if (!container) {
      return;
    }

    if (!dashboard.timeline || !dashboard.timeline.labels.length || !dashboard.timeline.datasets.length) {
      renderEmptyState(container, 'No vote momentum data yet for this range.');
      return;
    }

    const activeDatasets = dashboard.timeline.datasets.filter((dataset, index) => !hiddenTimelineDatasets.has(index));

    if (!activeDatasets.length) {
      renderEmptyState(container, 'Select at least one legend chip to view vote momentum.');
      return;
    }

    const width = 920;
    const height = 320;
    const padding = { top: 16, right: 24, bottom: 42, left: 42 };
    const svg = createSvg(width, height);
    const labels = dashboard.timeline.labels;
    const datasets = activeDatasets;
    const maxValue = Math.max(1, ...datasets.flatMap((dataset) => dataset.data));
    const innerWidth = width - padding.left - padding.right;
    const innerHeight = height - padding.top - padding.bottom;

    for (let i = 0; i <= 4; i += 1) {
      const y = padding.top + (innerHeight / 4) * i;
      const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      line.setAttribute('x1', padding.left);
      line.setAttribute('x2', width - padding.right);
      line.setAttribute('y1', y);
      line.setAttribute('y2', y);
      line.setAttribute('class', 'kosher-analytics-chart__grid-line');
      svg.appendChild(line);

      const valueLabel = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      valueLabel.setAttribute('x', 4);
      valueLabel.setAttribute('y', y + 4);
      valueLabel.setAttribute('class', 'kosher-analytics-chart__axis-label');
      valueLabel.textContent = formatNumber(Math.round(maxValue - (maxValue / 4) * i));
      svg.appendChild(valueLabel);
    }

    datasets.forEach((dataset, datasetIndex) => {
      const points = dataset.data.map((value, index) => {
        const x = padding.left + (labels.length === 1 ? innerWidth / 2 : (innerWidth / (labels.length - 1)) * index);
        const y = padding.top + innerHeight - ((value / maxValue) * innerHeight);
        return { x, y };
      });

      const linePath = points.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' ');
      const areaPath = `${linePath} L ${points[points.length - 1].x} ${padding.top + innerHeight} L ${points[0].x} ${padding.top + innerHeight} Z`;
      const color = dataset.color || '#7A147A';

      const area = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      area.setAttribute('d', areaPath);
      area.setAttribute('fill', color);
      area.setAttribute('class', 'kosher-analytics-chart__area');
      svg.appendChild(area);

      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', linePath);
      path.setAttribute('stroke', color);
      path.setAttribute('class', 'kosher-analytics-chart__line');
      path.style.animationDelay = `${datasetIndex * 0.08}s`;
      svg.appendChild(path);

      points.forEach((point, pointIndex) => {
        const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('cx', point.x);
        circle.setAttribute('cy', point.y);
        circle.setAttribute('r', 4);
        circle.setAttribute('fill', color);
        circle.setAttribute('class', 'kosher-analytics-chart__point');
        circle.style.animationDelay = `${0.18 + pointIndex * 0.03}s`;
        svg.appendChild(circle);
      });
    });

    labels.forEach((label, index) => {
      const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      text.setAttribute('x', padding.left + (labels.length === 1 ? innerWidth / 2 : (innerWidth / (labels.length - 1)) * index));
      text.setAttribute('y', height - 12);
      text.setAttribute('text-anchor', labels.length > 6 ? (index === 0 ? 'start' : index === labels.length - 1 ? 'end' : 'middle') : 'middle');
      text.setAttribute('class', 'kosher-analytics-chart__axis-label');
      text.textContent = label;
      svg.appendChild(text);
    });

    const marker = document.createElementNS('http://www.w3.org/2000/svg', 'line');
    marker.setAttribute('y1', padding.top);
    marker.setAttribute('y2', height - padding.bottom);
    marker.setAttribute('class', 'kosher-poll-analytics__marker');
    marker.style.display = 'none';
    svg.appendChild(marker);

    const overlay = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
    overlay.setAttribute('x', padding.left);
    overlay.setAttribute('y', padding.top);
    overlay.setAttribute('width', innerWidth);
    overlay.setAttribute('height', innerHeight);
    overlay.setAttribute('fill', 'transparent');
    overlay.style.cursor = 'crosshair';
    svg.appendChild(overlay);

    container.innerHTML = '';
    container.appendChild(svg);

    const tooltip = document.createElement('div');
    tooltip.className = 'kosher-poll-analytics__tooltip';
    tooltip.hidden = true;
    container.appendChild(tooltip);

    const getIndexFromClientX = (clientX) => {
      const rect = container.getBoundingClientRect();
      const scaledX = ((clientX - rect.left) / rect.width) * width;
      const relativeX = Math.max(padding.left, Math.min(width - padding.right, scaledX)) - padding.left;

      if (labels.length <= 1) {
        return 0;
      }

      return Math.max(0, Math.min(labels.length - 1, Math.round(relativeX / (innerWidth / (labels.length - 1)))));
    };

    const updateTooltip = (clientX, clientY) => {
      const index = getIndexFromClientX(clientX);
      const pointX = padding.left + (labels.length === 1 ? innerWidth / 2 : (innerWidth / (labels.length - 1)) * index);

      marker.style.display = 'block';
      marker.setAttribute('x1', pointX);
      marker.setAttribute('x2', pointX);

      tooltip.hidden = false;
      tooltip.innerHTML = `
        <strong>${labels[index]}</strong>
        ${datasets.map((dataset) => `
          <div class="kosher-poll-analytics__tooltip-row">
            <span class="kosher-poll-analytics__tooltip-swatch" style="background:${dataset.color || '#7A147A'}"></span>
            <span>${dataset.label}</span>
            <strong>${formatNumber(dataset.data[index] || 0)}</strong>
          </div>
        `).join('')}
      `;

      const rect = container.getBoundingClientRect();
      const tooltipX = Math.min(rect.width - 12, Math.max(12, clientX - rect.left + 14));
      const tooltipY = Math.max(12, clientY - rect.top - 18);

      tooltip.style.left = `${tooltipX}px`;
      tooltip.style.top = `${tooltipY}px`;
    };

    overlay.addEventListener('mousemove', (event) => {
      updateTooltip(event.clientX, event.clientY);
    });

    overlay.addEventListener('mouseleave', () => {
      marker.style.display = 'none';
      tooltip.hidden = true;
    });
  };

  const renderOptionMixChart = () => {
    const chartContainer = document.getElementById('kosher-poll-analytics-option-mix-chart');
    const listContainer = document.getElementById('kosher-poll-analytics-option-mix-list');

    if (!chartContainer || !listContainer) {
      return;
    }

    listContainer.innerHTML = '';

    if (!dashboard.optionMix || !dashboard.optionMix.length) {
      renderEmptyState(chartContainer, 'No option mix available yet.');
      renderEmptyState(listContainer, 'Vote distribution will appear here once responses start coming in.');
      return;
    }

    const size = 280;
    const radius = 98;
    const circumference = 2 * Math.PI * radius;
    const total = dashboard.optionMix.reduce((sum, item) => sum + item.value, 0) || 1;
    const svg = createSvg(size, size);
    const center = size / 2;

    const track = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
    track.setAttribute('cx', center);
    track.setAttribute('cy', center);
    track.setAttribute('r', radius);
    track.setAttribute('class', 'kosher-analytics-chart__donut-track');
    svg.appendChild(track);

    let offset = 0;

    dashboard.optionMix.forEach((item) => {
      const ring = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
      const dash = (item.value / total) * circumference;

      ring.setAttribute('cx', center);
      ring.setAttribute('cy', center);
      ring.setAttribute('r', radius);
      ring.setAttribute('transform', `rotate(-90 ${center} ${center})`);
      ring.setAttribute('stroke', item.color || '#7A147A');
      ring.setAttribute('stroke-dashoffset', -offset);
      ring.style.setProperty('--dash', `${dash} ${circumference - dash}`);
      ring.setAttribute('class', 'kosher-analytics-chart__donut-ring');
      svg.appendChild(ring);

      offset += dash;

      const listItem = document.createElement('div');
      listItem.className = 'kosher-analytics-list__item';
      listItem.innerHTML = `
        <span class="kosher-analytics-list__swatch" style="background:${item.color || '#7A147A'}"></span>
        <span class="kosher-analytics-list__label">${item.label}</span>
        <span class="kosher-analytics-list__value">${formatNumber(item.value)} · ${item.percent}%</span>
      `;
      listContainer.appendChild(listItem);
    });

    chartContainer.innerHTML = '';
    chartContainer.appendChild(svg);
  };

  const renderBarsChart = (containerId, items, emptyMessage) => {
    const container = document.getElementById(containerId);

    if (!container) {
      return;
    }

    if (!items || !items.length) {
      renderEmptyState(container, emptyMessage);
      return;
    }

    const width = 560;
    const rowHeight = 36;
    const padding = { top: 18, right: 20, bottom: 12, left: 150 };
    const height = padding.top + padding.bottom + items.length * rowHeight;
    const innerWidth = width - padding.left - padding.right;
    const maxValue = Math.max(1, ...items.map((item) => item.value));
    const svg = createSvg(width, height);

    const defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
    defs.innerHTML = `
      <linearGradient id="kosher-poll-analytics-bar-gradient" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="#5E0F5E"></stop>
        <stop offset="60%" stop-color="#CC49CC"></stop>
        <stop offset="100%" stop-color="#DFC7DF"></stop>
      </linearGradient>
    `;
    svg.appendChild(defs);

    items.forEach((item, index) => {
      const y = padding.top + index * rowHeight;
      const barWidth = (item.value / maxValue) * innerWidth;

      const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      label.setAttribute('x', 0);
      label.setAttribute('y', y + 18);
      label.setAttribute('class', 'kosher-analytics-chart__axis-label');
      label.textContent = item.label;
      svg.appendChild(label);

      const track = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
      track.setAttribute('x', padding.left);
      track.setAttribute('y', y);
      track.setAttribute('rx', 8);
      track.setAttribute('ry', 8);
      track.setAttribute('width', innerWidth);
      track.setAttribute('height', 16);
      track.setAttribute('class', 'kosher-analytics-chart__bar-track');
      svg.appendChild(track);

      const bar = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
      bar.setAttribute('x', padding.left);
      bar.setAttribute('y', y);
      bar.setAttribute('rx', 8);
      bar.setAttribute('ry', 8);
      bar.setAttribute('width', Math.max(8, barWidth));
      bar.setAttribute('height', 16);
      bar.setAttribute('class', 'kosher-analytics-chart__bar');
      bar.setAttribute('fill', item.color || 'url(#kosher-poll-analytics-bar-gradient)');
      bar.style.animationDelay = `${index * 0.08}s`;
      svg.appendChild(bar);

      const value = document.createElementNS('http://www.w3.org/2000/svg', 'text');
      value.setAttribute('x', width - 2);
      value.setAttribute('y', y + 18);
      value.setAttribute('text-anchor', 'end');
      value.setAttribute('class', 'kosher-analytics-chart__axis-label');
      value.textContent = formatNumber(item.value);
      svg.appendChild(value);
    });

    container.innerHTML = '';
    container.appendChild(svg);
  };

  document.addEventListener('DOMContentLoaded', () => {
    animateCounters();
    renderLegend();
    renderTimelineChart();
    renderOptionMixChart();
    renderBarsChart('kosher-poll-analytics-option-bars-chart', dashboard.optionBars, 'No option comparison data yet.');
    renderBarsChart('kosher-poll-analytics-peak-hours-chart', dashboard.peakHours, 'No peak-hour voting data yet.');
  });
})();
