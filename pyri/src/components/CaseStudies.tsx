import { useInView } from '../hooks/useInView';

const items = [
  { type: 'Partner', title: 'Anthropic Partners with Pyri to Bring Generative AI to Enterprises', href: '#' },
  { type: 'Partner', title: 'Meta and Pyri Partner to Drive Enterprise Adoption of Llama', href: '#' },
  { type: 'Case Studies', title: 'Customer Case Study: Cohere', href: '#' },
  { type: 'Blog', title: "Pyri's SEAL Research Lab Launches Expert-Evaluated LLM Leaderboards", href: '#' },
  { type: 'Blog', title: 'Why Is ChatGPT So Good?', href: '#' },
  { type: 'Dataset', title: 'Open Dataset: Ukraine Damage Identification', href: '#' },
  { type: 'Blog', title: "Meet Claude: Anthropic's rival to ChatGPT", href: '#' },
  { type: 'Blog', title: "How Much Better Is OpenAI's Newest GPT-3 Model?", href: '#' },
];

export function CaseStudies() {
  const { ref, isInView } = useInView();

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Case Studies & Resources
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-2xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          We've worked with the world's leading AI teams for years, and delivered more high-quality data than anybody else.
        </p>
        <div className="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {items.map((item, i) => (
            <a
              key={item.title}
              href={item.href}
              className={`block p-5 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-light)] no-underline text-[var(--pyri-text-primary)]
                transition-all duration-300 hover:bg-[var(--pyri-bg-hover)] hover:border-[var(--pyri-primary)]/30 hover:shadow-[var(--pyri-shadow-card)]
                ${isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-4'}`}
              style={{ transitionDelay: isInView ? `${100 + (i % 4) * 80}ms` : '0ms' }}
            >
              <span className="text-xs uppercase tracking-wider text-[var(--pyri-text-gray)]">{item.type}</span>
              <h3 className="text-base font-semibold mt-2 line-clamp-3">{item.title}</h3>
            </a>
          ))}
        </div>
        <div className="mt-12 flex flex-wrap gap-4">
          <a
            href="#"
            className="inline-flex items-center gap-1 px-5 py-3 rounded border border-[var(--pyri-primary)] bg-[var(--pyri-primary)] text-white font-medium text-sm no-underline transition-all duration-200 hover:bg-[var(--pyri-primary-hover)]"
          >
            Book a Demo <span aria-hidden>→</span>
          </a>
          <a
            href="#"
            className="inline-flex items-center gap-1 text-[var(--pyri-primary)] font-medium text-sm hover:underline no-underline"
          >
            Build AI <span aria-hidden>→</span>
          </a>
        </div>
      </div>
    </section>
  );
}
