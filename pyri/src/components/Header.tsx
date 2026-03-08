import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../contexts/AuthContext';

export function Header() {
  const [scrolled, setScrolled] = useState(false);
  const { user, loading, signOut } = useAuth();

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 20);
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  return (
    <header
      className={`sticky top-0 z-50 border-b transition-all duration-300 ${
        scrolled
          ? 'bg-[var(--pyri-bg-white)] shadow-[var(--pyri-shadow-card)] border-[var(--pyri-border-gray)]'
          : 'bg-[var(--pyri-bg-white)]/95 backdrop-blur border-[var(--pyri-gray-light)]'
      }`}
    >
      <nav className="max-w-7xl mx-auto px-6 flex items-center justify-between h-16" aria-label="Main">
        <Link
          to="/"
          className="text-xl font-semibold text-[var(--pyri-text-primary)] tracking-tight transition-opacity duration-200 hover:opacity-80"
        >
          Pyri
        </Link>
        <ul className="hidden md:flex items-center gap-8 list-none m-0 p-0">
          <li>
            <a href="#outcomes" className="text-[var(--pyri-text-secondary)] hover:text-[var(--pyri-text-primary)] text-sm font-medium no-underline transition-colors duration-200">
              Features
            </a>
          </li>
          <li>
            <a href="#how-it-works" className="text-[var(--pyri-text-secondary)] hover:text-[var(--pyri-text-primary)] text-sm font-medium no-underline transition-colors duration-200">
              How It Works
            </a>
          </li>
        </ul>
        <div className="flex items-center gap-4">
          {!loading && (
            <>
              {user ? (
                <div className="flex items-center gap-3">
                  <span className="text-sm text-[var(--pyri-text-secondary)] truncate max-w-[140px]" title={user.email}>
                    {user.email}
                  </span>
                  <button
                    type="button"
                    onClick={() => signOut()}
                    className="text-sm font-medium text-[var(--pyri-text-secondary)] hover:text-[var(--pyri-text-primary)] transition-colors duration-200"
                  >
                    Sign out
                  </button>
                </div>
              ) : (
                <>
                  <Link
                    to="/#cta"
                    className="hidden sm:inline-flex items-center gap-1 text-sm font-medium text-white bg-[var(--pyri-primary)] hover:bg-[var(--pyri-primary-hover)] rounded px-4 py-2 transition-all duration-200 no-underline"
                  >
                    Join the private beta
                  </Link>
                  <Link
                    to="/login"
                    className="text-sm font-medium text-[var(--pyri-text-secondary)] hover:text-[var(--pyri-text-primary)] no-underline transition-colors duration-200"
                  >
                    Sign In
                  </Link>
                  <Link
                    to="/signup"
                    className="text-sm font-medium text-white bg-[var(--pyri-primary)] hover:bg-[var(--pyri-primary-hover)] rounded px-4 py-2 no-underline transition-colors duration-200"
                  >
                    Sign up
                  </Link>
                </>
              )}
            </>
          )}
        </div>
      </nav>
    </header>
  );
}
