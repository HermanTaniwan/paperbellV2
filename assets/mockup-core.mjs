export const SIZE = 2000;
export const A5_RATIO = 148 / 210;
export const angleRad = angle => angle * Math.PI / 180;
export const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
export function dimensions(object) {
  return { width: object.width, height: object.width / (object.kind === 'paper' ? A5_RATIO : object.ratio) };
}
export function localPoint(point, object) {
  const a = -angleRad(object.angle), x = point.x - object.x, y = point.y - object.y;
  return { x: x * Math.cos(a) - y * Math.sin(a), y: x * Math.sin(a) + y * Math.cos(a) };
}
export function worldPoint(point, object) {
  const a = angleRad(object.angle);
  return { x: object.x + point.x * Math.cos(a) - point.y * Math.sin(a), y: object.y + point.x * Math.sin(a) + point.y * Math.cos(a) };
}
export function containsPoint(point, object) {
  const p = localPoint(point, object), d = dimensions(object);
  return Math.abs(p.x) <= d.width / 2 && Math.abs(p.y) <= d.height / 2;
}
export function bounds(object) {
  const {width, height} = dimensions(object), a = angleRad(object.angle);
  const w = Math.abs(width * Math.cos(a)) + Math.abs(height * Math.sin(a));
  const h = Math.abs(height * Math.cos(a)) + Math.abs(width * Math.sin(a));
  return { left: object.x - w / 2, right: object.x + w / 2, top: object.y - h / 2, bottom: object.y + h / 2 };
}
export function centerPapers(objects) {
  const papers = objects.filter(o => o.kind === 'paper');
  if (!papers.length) return;
  const all = papers.map(bounds);
  const dx = SIZE / 2 - (Math.min(...all.map(b => b.left)) + Math.max(...all.map(b => b.right))) / 2;
  const dy = SIZE / 2 - (Math.min(...all.map(b => b.top)) + Math.max(...all.map(b => b.bottom))) / 2;
  papers.forEach(o => { o.x += dx; o.y += dy; });
}
export function arrange(objects, layout) {
  const papers = objects.filter(o => o.kind === 'paper'), n = papers.length;
  if (!n) return;
  if (layout === 'grid') {
    const cols = Math.ceil(Math.sqrt(n)), rows = Math.ceil(n / cols);
    const width = Math.min(760, 1560 / cols, 1460 / rows * A5_RATIO);
    papers.forEach((o, i) => { o.width = width; o.angle = 0; o.x = SIZE / 2 + (i % cols - (cols - 1) / 2) * (width + 25); o.y = SIZE / 2 + (Math.floor(i / cols) - (rows - 1) / 2) * (width / A5_RATIO + 25); });
  } else {
    const width = n === 1 ? 850 : 690, step = n > 1 ? Math.min(width * .85, (1740 - width) / (n - 1)) : 0;
    const angles = [5, -2, 3, -4, 2, -3];
    papers.forEach((o, i) => { o.width = width; o.x = SIZE / 2 + (i - (n - 1) / 2) * step; o.y = SIZE / 2 + (layout === 'natural' ? [10, -15, 5, -10][i % 4] : 0); o.angle = layout === 'natural' ? angles[i % angles.length] : 0; });
  }
  centerPapers(objects);
}
export function validateProject(data) {
  if (!data || data.format !== 'paperbell-mockup' || data.version !== 1 || !Array.isArray(data.objects) || data.objects.length > 60) throw new Error('File proyek tidak valid (maksimum 60 objek).');
  const source = value => typeof value === 'string' && (value === '' || /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=\r\n]+$/.test(value) || /^assets\/mockup-(samples|backgrounds)\/[a-z0-9-]+\.(png|jpg|webp)$/.test(value));
  if (!data.background || !/^#[0-9a-f]{6}$/i.test(data.background.color) || !source(data.background.src)) throw new Error('Background proyek tidak valid.');
  const ids = new Set();
  for (const o of data.objects) {
    if (!o || !['paper','prop'].includes(o.kind) || typeof o.id !== 'string' || ids.has(o.id) || typeof o.name !== 'string' || o.name.length > 100 || !source(o.src)) throw new Error('Objek proyek tidak valid.');
    ids.add(o.id);
    o.thickness ??= o.kind === 'paper' ? 4 : 0;
    if (!Number.isFinite(o.thickness) || o.thickness < 0 || o.thickness > 40) throw new Error('Ketebalan kertas tidak valid.');
    if (![o.x,o.y,o.width,o.angle,o.ratio].every(Number.isFinite) || o.width < 20 || o.width > 4000 || Math.abs(o.x) > 10000 || Math.abs(o.y) > 10000 || Math.abs(o.angle) > 360 || o.ratio <= 0 || o.ratio > 100 || ![0,6,20].includes(o.holes) || typeof o.shadow !== 'boolean') throw new Error('Ukuran atau posisi objek tidak valid.');
    // Paper aspect ratios are always derived from A5, never trusted from a project file.
    if (o.kind === 'paper') o.ratio = A5_RATIO;
  }
  return data;
}
