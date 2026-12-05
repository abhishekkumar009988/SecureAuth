import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import axios from 'axios';
import { accept, api, message } from './api';
import { safePath } from './auth';
import { Field, FormLayout, Notice, Strength, email, strong } from './forms';

const confirmed = { password: strong, password_confirmation: z.string() };
const match = (v: { password: string; password_confirmation: string }) =>
  v.password === v.password_confirmation;
const mismatch = {
  path: ['password_confirmation'],
  message: 'Passwords do not match.',
};
export const schemas = {
  login: z.object({
    email,
    password: z.string().min(1, 'Enter your password.'),
    remember: z.boolean().optional(),
  }),
  register: z
    .object({
      name: z.string().trim().min(1, 'Enter your full name.').max(100),
      email,
      ...confirmed,
    })
    .refine(match, mismatch),
  verify: z.object({
    email,
    code: z.string().regex(/^\d{6}$/, 'Enter the 6-digit code.'),
  }),
  forgot: z.object({ email }),
  reset: z.object(confirmed).refine(match, mismatch),
  'verify-link': z.object({}),
};
type Mode = keyof typeof schemas;
type Values = {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  code: string;
  remember: boolean;
};
const titles: Record<Mode, string> = {
  login: 'Sign in',
  register: 'Create an account',
  verify: 'Verify your email',
  forgot: 'Forgot password?',
  'verify-link': 'Confirm your email',
  reset: 'Reset your password',
};
const actions: Record<Mode, string> = {
  login: 'Sign in',
  register: 'Create account',
  verify: 'Verify email',
  forgot: 'Send reset link',
  'verify-link': 'Confirm email',
  reset: 'Save password',
};
export function AuthPage({ mode }: { mode: Mode }) {
  const navigate = useNavigate(),
    location = useLocation();
  const [receipt, setReceipt] = useState(''),
    [error, setError] = useState(''),
    [providers, setProviders] = useState<string[]>([]);
  const [wait, setWait] = useState(
    mode === 'verify' && location.state?.sent ? 60 : 0,
  );
  const [token] = useState(() => window.location.hash.slice(1));
  const {
    register,
    handleSubmit,
    watch,
    setError: setField,
    formState: { errors, isSubmitting },
  } = useForm<Values>({
    resolver: zodResolver(schemas[mode]) as never,
    defaultValues: { email: location.state?.email || '', remember: false },
    mode: 'onTouched',
  });
  useEffect(() => {
    document.title = titles[mode] + ' · SecureAuth';
    if (token)
      window.history.replaceState(
        window.history.state,
        '',
        window.location.pathname + window.location.search,
      );
    if (mode === 'login')
      api
        .get('/providers')
        .then((r) => setProviders(r.data.providers))
        .catch(() => {});
  }, [mode, token]);
  useEffect(() => {
    if (wait <= 0) return;
    const t = setTimeout(() => setWait(wait - 1), 1000);
    return () => clearTimeout(t);
  }, [wait]);
  async function submit(v: Values) {
    setError('');
    setReceipt('');
    try {
      switch (mode) {
        case 'login': {
          const r = await api.post('/auth/login', v);
          accept(r.data);
          localStorage.setItem('sa-session', String(Date.now()));
          navigate(safePath(location.state?.from), { replace: true });
          break;
        }
        case 'register':
          await api.post('/auth/register', v);
          navigate('/verify', { state: { email: v.email, sent: true } });
          break;
        case 'verify':
          await api.post('/auth/verify-otp', v);
          navigate('/login', {
            state: {
              email: v.email,
              notice: 'Email verified. You can sign in.',
            },
            replace: true,
          });
          break;
        case 'verify-link':
          await api.post('/auth/verify-email', { token });
          navigate('/login', {
            state: { notice: 'Email verified.' },
            replace: true,
          });
          break;
        case 'forgot':
          setReceipt((await api.post('/auth/forgot-password', v)).data.message);
          break;
        case 'reset':
          await api.post('/auth/reset-password', { ...v, token });
          navigate('/login', {
            state: { notice: 'Password saved. Sign in again.' },
            replace: true,
          });
          break;
      }
    } catch (e) {
      if (
        axios.isAxiosError(e) &&
        e.response?.data.code === 'verification_required'
      ) {
        navigate('/verify', { state: { email: v.email } });
        return;
      }
      if (axios.isAxiosError(e) && e.response?.data.errors) {
        for (const [k, m] of Object.entries(e.response.data.errors)) {
          if (k in v)
            setField(k as keyof Values, {
              message: String((m as string[])[0]),
            });
          else setError(message(e));
        }
      } else setError(message(e));
    }
  }
  async function resend() {
    try {
      const address = email.safeParse(watch('email'));
      if (!address.success) {
        setField('email', { message: 'Enter a valid email address.' });
        return;
      }
      await api.post('/auth/resend-otp', { email: address.data });
      setWait(60);
      setReceipt('Check your inbox for a new code.');
      setError('');
    } catch (e) {
      setError(message(e));
    }
  }
  const pass = watch('password') || '';
  return (
    <FormLayout title={titles[mode]}>
      {mode === 'verify' && (
        <p className="sub">Enter the 6-digit code from your email.</p>
      )}
      {mode === 'forgot' && !receipt && (
        <p className="sub">Enter your email to reset your password.</p>
      )}
      <Notice text={error} error />
      <Notice
        text={
          receipt ||
          location.state?.notice ||
          (location.search === '?social=failed'
            ? 'Social sign-in failed. Try again or use your email.'
            : '')
        }
      />
      {!(mode === 'forgot' && receipt) && (
        <form onSubmit={handleSubmit(submit)} noValidate>
          {mode === 'register' && (
            <Field
              label="Full name"
              autoComplete="name"
              {...register('name')}
              error={errors.name?.message}
            />
          )}
          {['login', 'register', 'forgot', 'verify'].includes(mode) && (
            <Field
              label="Email"
              type="email"
              autoComplete="email"
              spellCheck={false}
              {...register('email')}
              error={errors.email?.message}
            />
          )}
          {['login', 'register', 'reset'].includes(mode) && (
            <Field
              label="Password"
              type="password"
              autoComplete={
                mode === 'login' ? 'current-password' : 'new-password'
              }
              {...register('password')}
              error={errors.password?.message}
              right={
                mode === 'login' && <Link to="/forgot">Forgot password?</Link>
              }
            />
          )}
          {['register', 'reset'].includes(mode) && (
            <>
              <Strength value={pass} />
              <Field
                label="Confirm password"
                type="password"
                autoComplete="new-password"
                {...register('password_confirmation')}
                error={errors.password_confirmation?.message}
              />
            </>
          )}
          {mode === 'login' && (
            <label className="check">
              <input type="checkbox" {...register('remember')} />
              Remember me
            </label>
          )}
          {mode === 'verify' && (
            <Field
              label="Verification code"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              autoFocus
              {...register('code')}
              error={errors.code?.message}
            />
          )}
          <button
            className="primary"
            disabled={
              isSubmitting ||
              ((mode === 'verify-link' || mode === 'reset') && !token)
            }
          >
            {isSubmitting ? 'Please wait…' : actions[mode]}
          </button>
        </form>
      )}
      {(mode === 'verify-link' || mode === 'reset') && !token && (
        <Notice text="Open the link in your email to continue." error />
      )}
      {mode === 'verify' && (
        <button className="textbtn" onClick={resend} disabled={wait > 0}>
          {wait ? 'Resend in ' + wait + 's' : 'Resend code'}
        </button>
      )}
      {mode === 'login' && providers.length > 0 && (
        <div className="socials">
          {providers.map((p) => (
            <a key={p} className="secondary" href={'/oauth/' + p + '/redirect'}>
              Continue with {p === 'github' ? 'GitHub' : 'Google'}
            </a>
          ))}
        </div>
      )}
      <p className="formfoot">
        {mode === 'login' ? (
          <>
            New here? <Link to="/register">Create an account</Link>
          </>
        ) : mode === 'register' ? (
          <>
            Already have an account? <Link to="/login">Sign in</Link>
          </>
        ) : (
          <Link to="/login">Back to sign in</Link>
        )}
      </p>
    </FormLayout>
  );
}
