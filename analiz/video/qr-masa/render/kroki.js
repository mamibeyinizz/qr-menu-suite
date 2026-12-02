// Ortak 3B kroki (video + kapak). three.js yerel kopya: vendor/three
import * as THREE from './vendor/three/three.module.js';
export const COL = { krem: 0xF4F1E8, z0: 0x0D2B22, z1: 0x1E3D2F, gold: 0xC9A84C };
const mix = (a, b, k) => new THREE.Color(a).lerp(new THREE.Color(b), k);

export function qrCanvas(m, px, quiet, dark = '#0D2B22', light = '#FFFFFF') {
  const n = m.length, c = document.createElement('canvas'); c.width = c.height = px;
  const x = c.getContext('2d'); x.fillStyle = light; x.fillRect(0, 0, px, px);
  const cell = px / (n + quiet * 2); x.fillStyle = dark;
  for (let r = 0; r < n; r++) for (let q = 0; q < n; q++) if (m[r][q]) {
    const x0 = Math.round((q + quiet) * cell), y0 = Math.round((r + quiet) * cell);
    x.fillRect(x0, y0, Math.round((q + quiet + 1) * cell) - x0, Math.round((r + quiet + 1) * cell) - y0);
  }
  return c;
}

export function buildKroki({ canvas, w, h, qr, nums, cam, floor = [11, 6.6], layout }) {
  const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, preserveDrawingBuffer: true });
  renderer.setPixelRatio(1); renderer.setSize(w, h, false); renderer.setClearColor(0x000000, 0);
  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(cam.fov, w / h, 0.1, 100);
  camera.position.set(...cam.pos); camera.lookAt(...cam.look); if (cam.offY) camera.setViewOffset(w, h, 0, -cam.offY, w, h); camera.updateMatrixWorld(); camera.updateProjectionMatrix();
  scene.add(new THREE.HemisphereLight(0xffffff, 0x8899aa, 1.55));
  const dl = new THREE.DirectionalLight(0xffffff, 1.2); dl.position.set(-4, 10, 6); scene.add(dl);
  const std = (c, r = 0.85) => new THREE.MeshStandardMaterial({ color: c, roughness: r, metalness: 0 });

  const floorM = std(0xE6E1CF), wallM = std(COL.z0), chairM = std(COL.z1), tableM = std(COL.krem, 0.6), edgeM = std(COL.z1);
  const fl = new THREE.Mesh(new THREE.BoxGeometry(floor[0], 0.2, floor[1]), floorM); fl.position.y = -0.1; scene.add(fl);
  const wt = 0.16, W = floor[0], D = floor[1];
  [[0, -D / 2 - wt / 2, W + wt * 2, wt], [0, D / 2 + wt / 2, W + wt * 2, wt]].forEach(([x, z, a, b]) => {
    const m = new THREE.Mesh(new THREE.BoxGeometry(a, 0.34, b), wallM); m.position.set(x, 0.07, z); scene.add(m); });
  [[-W / 2 - wt / 2, 0], [W / 2 + wt / 2, 0]].forEach(([x, z]) => {
    const m = new THREE.Mesh(new THREE.BoxGeometry(wt, 0.34, D), wallM); m.position.set(x, 0.07, z); scene.add(m); });

  const xs = layout?.xs || [-3.4, 0, 3.4], zs = layout?.zs || [-1.65, 1.65];
  const tables = [], texs = [];
  nums.forEach((num, i) => {
    const g = new THREE.Group(); g.position.set(xs[i % 3], 0, zs[Math.floor(i / 3)]); scene.add(g);
    const base = new THREE.Mesh(new THREE.CylinderGeometry(0.98, 0.98, 0.16, 48), edgeM); base.position.y = 0.08; g.add(base);
    const top = new THREE.Mesh(new THREE.CylinderGeometry(0.9, 0.9, 0.06, 48), tableM); top.position.y = 0.19; g.add(top);
    [-1.3, 1.3].forEach((dx) => { const c = new THREE.Mesh(new THREE.CylinderGeometry(0.36, 0.36, 0.12, 24), chairM); c.position.set(dx, 0.06, 0); g.add(c); });
    const tex = new THREE.CanvasTexture(qrCanvas(qr.ortak.m, 256, 2)); tex.magFilter = THREE.NearestFilter; tex.minFilter = THREE.LinearFilter; tex.generateMipmaps = false;
    tex.colorSpace = THREE.SRGBColorSpace;
    const card = new THREE.Mesh(new THREE.PlaneGeometry(1.12, 1.12), new THREE.MeshBasicMaterial({ map: tex }));
    card.rotation.x = -Math.PI / 2; card.position.y = 0.232; g.add(card);
    const ring = new THREE.Mesh(new THREE.RingGeometry(1.12, 1.3, 64), new THREE.MeshBasicMaterial({ color: COL.gold, transparent: true, opacity: 0, side: THREE.DoubleSide }));
    ring.rotation.x = -Math.PI / 2; ring.position.y = 0.26; g.add(ring);
    tables.push({ g, num, tex, ring, card }); texs.push(tex);
  });
  const api = {
    renderer, scene, camera, tables, w, h, THREE,
    setUnique(on) {
      tables.forEach((t) => {
        const m = on ? qr.masalar[String(t.num)].m : qr.ortak.m;
        t.tex.image = qrCanvas(m, 256, 2); t.tex.needsUpdate = true;
      });
    },
    setTheme(k) {
      floorM.color.copy(mix(0xE6E1CF, 0x1B4435, k)); wallM.color.copy(mix(COL.z0, 0x2F6B53, k));
      chairM.color.copy(mix(COL.z1, 0x3C7A5F, k)); edgeM.color.copy(mix(COL.z1, 0x2F6B53, k));
    },
    ring(i, op, sc = 1) { const r = tables[i].ring; r.material.opacity = op; r.scale.setScalar(sc); },
    project(i) { const v = tables[i].g.position.clone().setY(0.25).project(camera); return { x: (v.x + 1) / 2 * w, y: (1 - v.y) / 2 * h }; },
    render() { renderer.render(scene, camera); },
  };
  return api;
}
