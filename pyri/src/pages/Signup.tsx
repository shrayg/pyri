import { useState } from 'react';
import { Link } from 'react-router-dom';
import { supabase } from '../lib/supabase';

export function Signup() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [message, setMessage] = useState<string | null>(null);

  const handleEmailSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError(null);
    setMessage(null);
    setLoading(true);
    const { error: err } = await supabase.auth.signUp({
      email,
      password,
      options: { emailRedirectTo: `${window.location.origin}/` },
    });
    setLoading(false);
    if (err) {
      setError(err.message);
      return;
    }
    setMessage('Check your email for the confirmation link.');
  };

  const handleOAuth = async (provider: 'google' | 'github') => {
    setError(null);
    const { error: err } = await supabase.auth.signInWithOAuth({
      provider,
      options: { redirectTo: `${window.location.origin}/` },
    });
    if (err) setError(err.message);
  };

  return (
    <div className="min-h-screen bg-[var(--pyri-bg-light)] flex flex-col items-center justify-center px-6 py-12">
      <div className="w-full max-w-[400px]">
        <Link
          to="/"
          className="inline-block text-xl font-semibold text-[var(--pyri-text-primary)] mb-8 hover:opacity-80 transition-opacity"
        >
          Pyri
        </Link>
        <div className="rounded-2xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] p-8 shadow-[var(--pyri-shadow-card)]">
          <h1 className="text-2xl font-semibold text-[var(--pyri-text-primary)] mb-1">
            Create an account
          </h1>
          <p className="text-[var(--pyri-text-secondary)] text-sm mb-6">
            Get started with Pyri. Sign up with Google, GitHub, or email.
          </p>

          <div className="flex flex-col gap-3 mb-5">
            <button
              type="button"
              onClick={() => handleOAuth('google')}
              className="flex items-center justify-center gap-3 w-full px-4 py-3 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] font-medium text-sm hover:bg-[var(--pyri-bg-hover)] focus:outline-none focus:ring-2 focus:ring-[var(--pyri-primary)] focus:ring-offset-2 transition-colors"
            >
              <GoogleIcon className="w-5 h-5" />
              Continue with Google
            </button>
            <button
              type="button"
              onClick={() => handleOAuth('github')}
              className="flex items-center justify-center gap-3 w-full px-4 py-3 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] font-medium text-sm hover:bg-[var(--pyri-bg-hover)] focus:outline-none focus:ring-2 focus:ring-[var(--pyri-primary)] focus:ring-offset-2 transition-colors"
            >
              <GitHubIcon className="w-5 h-5" />
              Continue with GitHub
            </button>
          </div>

          <div className="relative my-6">
            <span className="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 bg-[var(--pyri-bg-white)] px-3 text-xs text-[var(--pyri-text-gray)]">
              or
            </span>
            <hr className="border-[var(--pyri-gray-light)]" />
          </div>

          <form onSubmit={handleEmailSubmit} className="flex flex-col gap-4">
            <div>
              <label htmlFor="signup-email" className="block text-sm font-medium text-[var(--pyri-text-primary)] mb-1.5">
                Email
              </label>
              <input
                id="signup-email"
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                placeholder="you@example.com"
                required
                autoComplete="email"
                className="w-full px-4 py-3 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] placeholder:text-[var(--pyri-text-gray)] focus:outline-none focus:border-[var(--pyri-primary)] focus:ring-1 focus:ring-[var(--pyri-primary)] transition-colors"
              />
            </div>
            <div>
              <label htmlFor="signup-password" className="block text-sm font-medium text-[var(--pyri-text-primary)] mb-1.5">
                Password
              </label>
              <input
                id="signup-password"
                type="password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                placeholder="At least 6 characters"
                required
                minLength={6}
                autoComplete="new-password"
                className="w-full px-4 py-3 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] placeholder:text-[var(--pyri-text-gray)] focus:outline-none focus:border-[var(--pyri-primary)] focus:ring-1 focus:ring-[var(--pyri-primary)] transition-colors"
              />
            </div>
            {error && (
              <p className="text-sm text-[var(--pyri-red)]" role="alert">
                {error}
              </p>
            )}
            {message && (
              <p className="text-sm text-[var(--pyri-green)]" role="status">
                {message}
              </p>
            )}
            <button
              type="submit"
              disabled={loading}
              className="w-full py-3 rounded-xl bg-[var(--pyri-primary)] text-white font-medium text-sm hover:bg-[var(--pyri-primary-hover)] focus:outline-none focus:ring-2 focus:ring-[var(--pyri-primary)] focus:ring-offset-2 disabled:opacity-60 transition-colors"
            >
              {loading ? 'Creating account…' : 'Sign up with email'}
            </button>
          </form>

          <p className="mt-6 text-center text-sm text-[var(--pyri-text-secondary)]">
            Already have an account?{' '}
            <Link to="/login" className="text-[var(--pyri-primary)] font-medium hover:underline">
              Sign in
            </Link>
          </p>
        </div>
      </div>
    </div>
  );
}

function GoogleIcon({ className }: { className?: string }) {
  return (
    <svg className={className} viewBox="0 0 24 24" aria-hidden>
      <path
        fill="#4285F4"
        d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
      />
      <path
        fill="#34A853"
        d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
      />
      <path
        fill="#FBBC05"
        d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"
      />
      <path
        fill="#EA4335"
        d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"
      />
    </svg>
  );
}

function GitHubIcon({ className }: { className?: string }) {
  return (
    <svg className={className} fill="currentColor" viewBox="0 0 24 24" aria-hidden>
      <path
        fillRule="evenodd"
        d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.531 1.032 1.531 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z"
        clipRule="evenodd"
      />
    </svg>
  );
}
