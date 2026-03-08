import { useInView } from '../hooks/useInView';

const cards = [
  {
    title: 'Public Sector',
    subtitle: 'Agentic Solutions for Defense and Intelligence',
    body: 'Orchestrate agent workflows for decision advantage.',
    href: '#',
  },
  {
    title: 'Enterprise',
    subtitle: 'Agentic Solutions for Enterprise AI Transformation',
    body: 'Deploy reliable AI agents that learn to improve outcomes.',
    href: '#',
  },
];

export function AgenticSection() {
  const { ref, isInView } = useInView();

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Agentic Solutions
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-2xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Transform your data and expertise into agentic solutions that continuously improve with human interaction.
        </p>
        <div className="grid md:grid-cols-2 gap-6">
          {cards.map((card, i) => (
            <a
              key={card.title}
              href={card.href}
              className={`block p-6 md:p-8 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-light)] no-underline text-[var(--pyri-text-primary)]
                transition-all duration-300 hover:bg-[var(--pyri-bg-hover)] hover:border-[var(--pyri-primary)]/30 hover:shadow-[var(--pyri-shadow-hover)]
                ${isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'}`}
              style={{ transitionDelay: isInView ? `${150 + i * 80}ms` : '0ms' }}
            >
              <h3 className="text-xl font-semibold text-[var(--pyri-text-primary)] mb-2">{card.title}</h3>
              <p className="text-[var(--pyri-text-secondary)] font-medium mb-2">{card.subtitle}</p>
              <p className="text-[var(--pyri-text-gray)]">{card.body}</p>
            </a>
          ))}
        </div>
      </div>
    </section>
  );
}
