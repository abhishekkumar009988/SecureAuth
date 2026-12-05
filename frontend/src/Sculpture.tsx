import { useEffect, useRef } from 'react';
import * as T from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
function rounded(path: T.Shape | T.Path, h: number, r: number) {
  path.moveTo(-h + r, -h);
  path.lineTo(h - r, -h);
  path.quadraticCurveTo(h, -h, h, -h + r);
  path.lineTo(h, h - r);
  path.quadraticCurveTo(h, h, h - r, h);
  path.lineTo(-h + r, h);
  path.quadraticCurveTo(-h, h, -h, h - r);
  path.lineTo(-h, -h + r);
  path.quadraticCurveTo(-h, -h, -h + r, -h);
}
export default function Sculpture() {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    let renderer: T.WebGLRenderer;
    try {
      renderer = new T.WebGLRenderer({
        alpha: true,
        antialias: true,
        powerPreference: 'low-power',
      });
    } catch {
      return;
    }
    const scene = new T.Scene(),
      camera = new T.PerspectiveCamera(35, 1, 0.1, 60),
      group = new T.Group(),
      pmrem = new T.PMREMGenerator(renderer);
    const room = new RoomEnvironment(),
      env = pmrem.fromScene(room, 0.03);
    scene.environment = env.texture;
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.65));
    renderer.toneMapping = T.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.45;
    el.appendChild(renderer.domElement);
    el.parentElement?.classList.add('rendered');
    const shape = new T.Shape(),
      hole = new T.Path();
    rounded(shape, 1.03, 0.28);
    rounded(hole, 0.78, 0.17);
    shape.holes.push(hole);
    const geometry = new T.ExtrudeGeometry(shape, {
      depth: 0.077,
      bevelEnabled: true,
      bevelSegments: 4,
      steps: 1,
      bevelSize: 0.047,
      bevelThickness: 0.035,
      curveSegments: 20,
    });
    geometry.center();
    const chrome = new T.MeshPhysicalMaterial({
      color: 0xd0d2d4,
      metalness: 1,
      roughness: 0.2,
      clearcoat: 1,
    });
    const graphite = new T.MeshPhysicalMaterial({
      color: 0x777b80,
      metalness: 0.95,
      roughness: 0.15,
      clearcoat: 1,
    });
    const glass = new T.MeshPhysicalMaterial({
      color: 0xf6f7f9,
      metalness: 0.4,
      roughness: 0.14,
      transparent: true,
      opacity: 0.77,
      clearcoat: 1,
    });
    for (let i = 0; i < 13; i++) {
      const ring = new T.Mesh(
        geometry,
        i === 5 || i === 6 ? glass : i % 4 === 0 ? graphite : chrome,
      );
      ring.position.z = (i - 6) * 0.122;
      ring.rotation.z = (i - 6) * 0.059;
      group.add(ring);
    }
    scene.add(group);
    camera.position.set(0, 0, 5.9);
    const light = new T.DirectionalLight(0xffffff, 4);
    light.position.set(-2, 4, 3);
    scene.add(light);
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    let frame = 0,
      visible = true,
      x = 0,
      y = 0;
    const draw = () => {
      frame = 0;
      if (!visible || document.hidden) return;
      group.rotation.set(
        -0.37 + y,
        0.66 + x,
        -0.47 + Math.min(scrollY / 2000, 0.4),
      );
      renderer.render(scene, camera);
    };
    const schedule = () => {
      if (!frame) frame = requestAnimationFrame(draw);
    };
    const resize = new ResizeObserver(() => {
      const w = el.clientWidth,
        h = el.clientHeight;
      if (!h) return;
      renderer.setSize(w, h);
      camera.aspect = w / h;
      camera.updateProjectionMatrix();
      schedule();
    });
    resize.observe(el);
    const io = new IntersectionObserver(([entry]) => {
      visible = entry.isIntersecting;
      schedule();
    });
    io.observe(el);
    function move(e: PointerEvent) {
      if (reduced) return;
      const rect = el!.getBoundingClientRect();
      x = ((e.clientX - rect.left) / rect.width - 0.5) * 0.24;
      y = ((e.clientY - rect.top) / rect.height - 0.5) * 0.17;
      schedule();
    }
    el.addEventListener('pointermove', move);
    if (!reduced)
      window.addEventListener('scroll', schedule, { passive: true });
    document.addEventListener('visibilitychange', schedule);
    schedule();
    return () => {
      el.removeEventListener('pointermove', move);
      window.removeEventListener('scroll', schedule);
      document.removeEventListener('visibilitychange', schedule);
      resize.disconnect();
      io.disconnect();
      cancelAnimationFrame(frame);
      geometry.dispose();
      chrome.dispose();
      graphite.dispose();
      glass.dispose();
      env.dispose();
      room.dispose();
      pmrem.dispose();
      renderer.dispose();
      renderer.domElement.remove();
      el.parentElement?.classList.remove('rendered');
    };
  }, []);
  return <div ref={ref} className="canvas" />;
}
