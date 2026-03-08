import { useInView } from '../hooks/useInView';

export function PoweringFrontier() {
  const { ref, isInView } = useInView();

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-white)] text-[var(--pyri-text-primary)] py-20 md:py-28 border-t border-[var(--pyri-gray-light)]">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Powering Frontier AI
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-2xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          Next Generation AI powered by world-class data.
        </p>
        <div
          className={`max-w-2xl p-6 md:p-8 rounded-xl border border-[var(--pyri-gray-light)] bg-[var(--pyri-bg-light)] transition-all duration-500 hover:border-[var(--pyri-primary)]/30 hover:shadow-[var(--pyri-shadow-card)]
            ${isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'}`}
          style={{ transitionDelay: isInView ? '150ms' : '0ms' }}
        >
          <h3 className="text-xl font-semibold text-[var(--pyri-text-primary)] mb-2">Generative AI</h3>
          <p className="text-[var(--pyri-text-secondary)] font-medium mb-3">Powering the next generation of Generative AI</p>
          <p className="text-[var(--pyri-text-gray)] leading-relaxed">
            Pyri Generative AI Data Engine powers many of the most advanced LLMs and generative models in the world through world-class RLHF, data generation, model evaluation, safety, and alignment.
          </p>
        </div>
      </div>
    </section>
  );
}
