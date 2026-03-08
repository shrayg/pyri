import { useInView } from '../hooks/useInView';

export function Footer() {
  const { ref, isInView } = useInView();

  return (
    <footer
      ref={ref as React.RefObject<HTMLElement>}
      className="bg-[var(--pyri-gray-dark)] text-white py-10"
    >
      <div className="max-w-7xl mx-auto px-6">
        <div className={`flex flex-col sm:flex-row align-items-center justify-center gap-6 sm:gap-10 transition-all duration-700 ${isInView ? 'opacity-100' : 'opacity-0'}`}>
          <a href="#" className="text-lg font-semibold text-white no-underline hover:opacity-90">
            Pyri
          </a>
          <a href="mailto:hello@pyri.com" className="text-white/90 hover:text-white no-underline">
            hello@pyri.com
          </a>
          <a href="#" className="text-white/90 hover:text-white no-underline">
            Privacy
          </a>
          <a href="#" className="text-white/90 hover:text-white no-underline">
            Terms
          </a>
        </div>
        <hr className="border-white/20 my-6" />
        <p className="text-center text-sm text-white/60 mb-0">
          © 2025 Pyri, Inc. All rights reserved.
        </p>
      </div>
    </footer>
  );
}
