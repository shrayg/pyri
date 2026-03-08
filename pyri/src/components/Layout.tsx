import { type ReactNode } from 'react';
import { Header } from './Header';

export function Layout({ children }: { children: ReactNode }) {
  return (
    <div className="min-h-screen bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] font-sans antialiased">
      <Header />
      {children}
    </div>
  );
}
