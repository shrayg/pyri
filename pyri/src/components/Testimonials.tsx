import { useState, useEffect } from 'react';
import { useInView } from '../hooks/useInView';

const testimonials = [
  {
    name: 'Mark Zuckerberg',
    role: 'Founder and CEO , Meta',
    quote: 'Pyri has been instrumental in helping us build and evaluate our AI systems.',
  },
  {
    name: 'Demis Hassabis',
    role: 'CEO , Deepmind',
    quote: 'World-class data and evaluation are critical to AI progress. Pyri delivers both.',
  },
  {
    name: 'Andrej Karpathy',
    role: 'Founder , EurekaLabsAI',
    quote: "Pyri's infrastructure and expertise have been key to training and aligning frontier models.",
  },
  {
    name: 'Nat Friedman',
    role: 'Entrepreneur and Investor , and Former CEO of GitHub',
    quote: "Pyri is building the foundational data layer that the entire AI industry relies on.",
  },
];

export function Testimonials() {
  const [slide, setSlide] = useState(0);
  const [direction, setDirection] = useState<'next' | 'prev'>('next');
  const { ref, isInView } = useInView();

  useEffect(() => {
    const t = setInterval(() => {
      setDirection('next');
      setSlide((s) => (s + 1) % testimonials.length);
    }, 5000);
    return () => clearInterval(t);
  }, []);

  const goTo = (index: number) => {
    setDirection(index > slide ? 'next' : 'prev');
    setSlide(index);
  };

  return (
    <section ref={ref as React.RefObject<HTMLElement>} className="bg-[var(--pyri-bg-light)] text-[var(--pyri-text-primary)] py-20 md:py-28 overflow-hidden">
      <div className="max-w-7xl mx-auto px-6">
        <h2
          className={`text-3xl md:text-4xl font-semibold text-[var(--pyri-text-primary)] mb-4 transition-all duration-700 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          We have changed the game of AI—hear it from our customers.
        </h2>
        <p
          className={`text-lg text-[var(--pyri-text-secondary)] max-w-2xl mb-12 transition-all duration-700 delay-75 ${
            isInView ? 'opacity-100 translate-y-0' : 'opacity-0 translate-y-6'
          }`}
        >
          From RLHF to data labeling to model evaluation to enterprise apps, learn from experts why Pyri is key to any AI strategy.
        </p>
        <div className="relative min-h-[200px]">
          {testimonials.map((t, i) => (
            <div
              key={t.name}
              className="absolute inset-0 flex flex-col justify-center"
              style={{
                transition: 'opacity 0.5s ease, transform 0.5s ease',
                opacity: i === slide ? 1 : 0,
                transform:
                  i === slide
                    ? 'translateX(0)'
                    : direction === 'next'
                      ? 'translateX(24px)'
                      : 'translateX(-24px)',
                pointerEvents: i === slide ? 'auto' : 'none',
              }}
            >
              <blockquote className="border-l-4 border-[var(--pyri-primary)] pl-6 py-4">
                <p className="text-xl md:text-2xl text-[var(--pyri-text-primary)] italic mb-6">
                  "{testimonials[slide].quote}"
                </p>
                <footer>
                  <cite className="not-italic font-semibold text-[var(--pyri-text-primary)]">
                    {testimonials[slide].name}
                  </cite>
                  <p className="text-[var(--pyri-text-gray)] text-sm mt-1">{testimonials[slide].role}</p>
                </footer>
              </blockquote>
            </div>
          ))}
        </div>
        <div className="flex gap-2 mt-8" aria-label="Testimonial slides">
          {testimonials.map((_, i) => (
            <button
              key={i}
              type="button"
              aria-label={`Slide ${i + 1}`}
              onClick={() => goTo(i)}
              className={`w-2.5 h-2.5 rounded-full transition-all duration-300 ${
                i === slide ? 'bg-[var(--pyri-primary)] scale-110' : 'bg-[var(--pyri-text-light-gray)] hover:bg-[var(--pyri-text-gray)]'
              }`}
            />
          ))}
        </div>
      </div>
    </section>
  );
}
