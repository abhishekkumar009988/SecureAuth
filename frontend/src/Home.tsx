import { lazy, Suspense, useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
const Sculpture = lazy(() => import('./Sculpture'));
export default function Home() {
  const ref = useRef<HTMLElement>(null);
  useEffect(() => {
    document.title = 'SecureAuth';
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    let clean: undefined | (() => void),
      active = true;
    Promise.all([import('gsap'), import('gsap/ScrollTrigger')]).then(
      ([{ gsap }, { ScrollTrigger }]) => {
        if (!active) return;
        gsap.registerPlugin(ScrollTrigger);
        const ctx = gsap.context(() => {
          gsap.from('.hero-copy', { y: 10, duration: 0.5 });
          gsap.to('.sculpture', {
            y: -24,
            ease: 'none',
            scrollTrigger: {
              trigger: '.hero',
              start: 'top top',
              end: 'bottom top',
              scrub: true,
            },
          });
        }, ref);
        clean = () => ctx.revert();
      },
    );
    return () => {
      active = false;
      clean?.();
    };
  }, []);
  return (
    <main ref={ref}>
      <section className="hero">
        <div className="hero-copy">
          <h1>
            Your account.
            <br />
            <em>Your space.</em>
          </h1>
          <p>Manage your identity, sign-in methods and devices in one place.</p>
          <div className="hero-actions">
            <Link className="primary" to="/register">
              Get started
            </Link>
            <Link className="secondary" to="/login">
              Sign in
            </Link>
          </div>
        </div>
        <div className="sculpture" aria-hidden="true">
          <div className="fallback">
            {Array.from({ length: 10 }, (_, i) => (
              <i
                key={i}
                style={{
                  transform:
                    'translate(-50%,-50%) rotate(-32deg) skew(8deg) translate(' +
                    -i * 2.4 +
                    'px,' +
                    i * 4 +
                    'px)',
                }}
              />
            ))}
          </div>
          <Suspense fallback={null}>
            <Sculpture />
          </Suspense>
        </div>
      </section>
      <section className="home-details" aria-label="Account information">
        <details id="how">
          <summary>How it works</summary>
          <p>Create an account, verify your email, then sign in.</p>
        </details>
        <details id="security">
          <summary>Security</summary>
          <p>Review sign-in activity and sign out devices you no longer use.</p>
        </details>
        <details id="features">
          <summary>Account settings</summary>
          <p>Update your profile, email, password and appearance.</p>
        </details>
      </section>
    </main>
  );
}
