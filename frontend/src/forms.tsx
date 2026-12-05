import {
  useEffect,
  useState,
  type InputHTMLAttributes,
  type ReactNode,
} from 'react';
import { Eye, EyeOff, Sun, Moon } from 'lucide-react';
import { Link } from 'react-router-dom';
import { z } from 'zod';
export const email = z.email('Enter a valid email address.').trim();
export const checks = [
  ['12 characters', (v: string) => Array.from(v).length >= 12],
  ['Uppercase', (v: string) => /[A-Z]/.test(v)],
  ['Lowercase', (v: string) => /[a-z]/.test(v)],
  ['Number', (v: string) => /[0-9]/.test(v)],
  ['Symbol', (v: string) => /[^a-zA-Z0-9\s]/.test(v)],
] as const;
export const strong = z
  .string()
  .refine(
    (v) => checks.every(([, fn]) => fn(v)),
    'Use 12 characters with uppercase, lowercase, a number and a symbol.',
  )
  .refine(
    (v) => new TextEncoder().encode(v).length <= 72,
    'Use at most 72 bytes.',
  );
export function Strength({ value }: { value: string }) {
  const [score, setScore] = useState<number | null>(null);
  useEffect(() => {
    let active = true;
    if (value)
      import('zxcvbn').then(({ default: scoreIt }) => {
        if (active) setScore(scoreIt(value.slice(0, 72)).score);
      });
    return () => {
      active = false;
    };
  }, [value]);
  if (!value) return null;
  return (
    <div className="strength">
      <meter
        aria-label="Password strength"
        min="0"
        max="4"
        value={score ?? 0}
      />
      <small>
        {checks
          .filter(([, test]) => !test(value))
          .map(([s]) => s)
          .join(' · ') ||
          (score !== null && score < 3 ? 'Try a longer phrase.' : '')}
      </small>
    </div>
  );
}
type FieldProps = InputHTMLAttributes<HTMLInputElement> & {
  label: string;
  error?: string;
  right?: ReactNode;
};
export function Field({
  label,
  error,
  right,
  id,
  name,
  type = 'text',
  ...props
}: FieldProps) {
  const [shown, setShown] = useState(false);
  const control = id || name || label.replace(/\W/g, '');
  return (
    <div className="field">
      <div className="fieldtop">
        <label htmlFor={control}>{label}</label>
        {right}
      </div>
      <div className="inputwrap">
        <input
          {...props}
          id={control}
          name={name}
          type={shown ? 'text' : type}
          aria-invalid={!!error}
          aria-describedby={error ? control + '-error' : undefined}
        />
        {type === 'password' && (
          <button
            className="reveal"
            type="button"
            aria-label={(shown ? 'Hide ' : 'Show ') + label.toLowerCase()}
            onClick={() => setShown(!shown)}
          >
            {shown ? <EyeOff size={18} /> : <Eye size={18} />}
          </button>
        )}
      </div>
      {error && (
        <small id={control + '-error'} role="alert">
          {error}
        </small>
      )}
    </div>
  );
}
export function Brand() {
  return (
    <Link to="/" className="brand" aria-label="SecureAuth home">
      <img src="/mark.svg" width="31" height="31" alt="" />
      SecureAuth
    </Link>
  );
}
export function applyTheme(theme: string) {
  localStorage.setItem('sa-theme', theme);
  document.documentElement.dataset.theme =
    theme === 'system'
      ? matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'dark'
      : theme;
}
export function ThemeButton() {
  const [, tick] = useState(0);
  let light = document.documentElement.dataset.theme === 'light';
  return (
    <button
      type="button"
      className="icon"
      aria-label={light ? 'Use dark theme' : 'Use light theme'}
      onClick={() => {
        applyTheme(light ? 'dark' : 'light');
        tick((x) => x + 1);
      }}
    >
      {light ? <Moon size={18} /> : <Sun size={18} />}
    </button>
  );
}
export function FormLayout({
  title,
  children,
}: {
  title: string;
  children: ReactNode;
}) {
  return (
    <main className="authmain">
      <section className="authbox">
        <h1>{title}</h1>
        {children}
      </section>
    </main>
  );
}
export function Notice({
  text,
  error = false,
}: {
  text: string;
  error?: boolean;
}) {
  return text ? (
    <p
      className={error ? 'notice error' : 'notice'}
      role={error ? 'alert' : 'status'}
    >
      {text}
    </p>
  ) : null;
}
