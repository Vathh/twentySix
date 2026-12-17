/**
 * Etykieta rzutu na tarczy (np. T20, D10, 15, Bull).
 * @param {number} baseValue segment (1–25)
 * @param {'double'|'triple'|null} modifier
 */
export function formatDartLabel(baseValue, modifier) {
	if (baseValue === 25) {
		if (modifier === 'double') return 'Bull';
		return '25';
	}
	if (modifier === 'triple') return `T${baseValue}`;
	if (modifier === 'double') return `D${baseValue}`;
	return String(baseValue);
}

export function formatVisitDartsLine(labels) {
	if (!labels?.length) return '';
	return labels.join(', ');
}

/**
 * Punkty z etykiety sektora (T20 → 60, D16 → 32, Bull → 50, 25 → 25).
 */
export function parseDartLabelPoints(label) {
	if (label == null) return 0;
	const s = String(label).trim();
	if (!s || s === '0' || /^miss$/i.test(s)) return 0;
	if (/^bull$/i.test(s) || s === '50') return 50;
	if (s === '25') return 25;
	const m = s.match(/^([TtDd])?(\d{1,2})$/);
	if (!m) return 0;
	const base = Number(m[2]);
	if (!Number.isFinite(base)) return 0;
	const prefix = m[1] ? m[1].toUpperCase() : '';
	if (prefix === 'T') return base * 3;
	if (prefix === 'D') return base * 2;
	return base;
}

export function sumVisitDartLabels(labels) {
	if (!labels?.length) return 0;
	return labels.reduce((sum, label) => sum + parseDartLabelPoints(label), 0);
}
