import { useState } from 'react';
import { useInView } from '../hooks/useInView';

const tabs = [
  {
    title: 'Fine-Tuning and RLHF',
    body: 'Adapt best-in-class foundation models to your business and your specific data to build sustainable, successful AI programs and data from your enterprise.',
  },
  {
    title: 'Foundation Models',
    body: 'Pyri partners or integrates with all of the leading AI models, from open-source to closed-source, including Google, Meta, Cohere, and more.',
  },
  {
    title: 'Enterprise Data',
    body: "Pyri's Data Engine enables you to integrate your enterprise data into the fold of these models, providing the base for long-term strategic differentiation.",
  },
  {
    title: 'Enterprise GenAI Platform',
    body: 'The only full-stack GenAI Platform for your Enterprise, powered by the Pyri Data Engine.',
  },
] as const;

export function FullStackSection() {
  const [activeIndex, setActiveIndex] = useState(0);
  const { ref, isInView } = useInView();

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] py-20 md:py-28">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Full-Stack AI Solutions
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-2xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Outcomes delivered with world-class data, models, agents, and deployment.
        </p>
        <div className="grid md:grid-cols-4 gap-4 mb-12">
          {tabs.map((tab, i) => (
            <button
              key={tab.title}
              type="button"
              onClick={() => setActiveIndex(i)}
              className={`text-left px-4 py-3 rounded-lg text-sm font-medium transition-all duration-300 ${
                activeIndex === i
                  ? 'bg-[var(--pyri-primary)] text-white border border-[var(--pyri-primary)]'
                  : 'bg-[var(--pyri-bg-white)] text-[var(--pyri-text-secondary)] hover:bg-[var(--pyri-bg-hover)] border border-[var(--pyri-gray-light)] hover:border-[var(--pyri-primary)]/30'
              }`}
            >
              {tab.title}
            </button>
          ))}
        </div>
        <div className="min-h-[120px] max-w-2xl relative">
          {tabs.map((tab, i) => (
            <p
              key={tab.title}
              className={`text-[var(--pyri-text-primary)] leading-relaxed transition-all duration-300 absolute inset-0 ${
                i === activeIndex
                  ? 'opacity-100 translate-y-0'
                  : 'opacity-0 translate-y-2 pointer-events-none'
              }`}
            >
              {tab.body}
            </p>
          ))}
        </div>
        <p
          className={`text-xs uppercase tracking-wider text-[var(--pyri-text-gray)] mt-12 transition-all duration-700 delay-150 ${
            isInView ? 'opacity-100' : 'opacity-0'
          }`}
        >
          Generative AI providers we partner with:
        </p>
        <div className="mt-4 flex flex-wrap gap-6 text-[var(--pyri-text-secondary)] text-sm">
          {['Google', 'Meta', 'Cohere', 'OpenAI', 'Anthropic'].map((name, i) => (
            <span
              key={name}
              className={`transition-all duration-500 ${isInView ? 'opacity-100' : 'opacity-0'}`}
              style={{ transitionDelay: `${200 + i * 50}ms` }}
            >
              {name}
            </span>
          ))}
        </div>
      </div>
    </section>
  );
}
