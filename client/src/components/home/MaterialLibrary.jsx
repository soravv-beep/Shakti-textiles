import { useEffect, useRef, useState } from 'react';
import SectionHeading from '../ui/SectionHeading.jsx';
import { useEnquiry } from '../../context/EnquiryContext.jsx';

/* Weave textures drawn as SVG patterns — one per fibre family. */
function WeaveSwatch({ kind, id }) {
  const patterns = {
    plain: (
      <pattern id={id} width="12" height="12" patternUnits="userSpaceOnUse">
        <path d="M0 6h12M6 0v12" stroke="currentColor" strokeWidth="2" />
      </pattern>
    ),
    tuft: (
      <pattern id={id} width="14" height="14" patternUnits="userSpaceOnUse">
        <path d="M1 11Q4 3 7 11Q10 3 13 11" fill="none" stroke="currentColor" strokeWidth="2" />
      </pattern>
    ),
    basket: (
      <pattern id={id} width="16" height="16" patternUnits="userSpaceOnUse">
        <rect width="8" height="8" fill="currentColor" />
        <rect x="8" y="8" width="8" height="8" fill="currentColor" />
      </pattern>
    ),
    twill: (
      <pattern id={id} width="12" height="12" patternUnits="userSpaceOnUse">
        <path d="M-3 3L3 -3M0 12L12 0M9 15L15 9" stroke="currentColor" strokeWidth="2.5" />
      </pattern>
    ),
  };
  return (
    <svg
      className="absolute inset-0 h-full w-full text-ruby/25 transition-transform duration-700 ease-out group-hover:scale-110"
      aria-hidden="true"
    >
      <defs>{patterns[kind]}</defs>
      <rect width="100%" height="100%" fill={`url(#${id})`} />
    </svg>
  );
}

const MATERIALS = [
  {
    kind: 'plain',
    name: 'Recycled Cotton',
    blurb: 'Post-industrial cotton waste re-spun into soft, durable yarn at our partner mills.',
    specs: ['60% recycled content', 'GRS-certified yarn'],
    uses: 'Dhurries · Bathmats · Throws',
  },
  {
    kind: 'tuft',
    name: 'Wool & Wool Blends',
    blurb: 'New Zealand wool tops, hand-tufted into dense pile that springs back season after season.',
    specs: ['Hand-tufted', '12 mm pile'],
    uses: 'Rugs · Carpets',
  },
  {
    kind: 'basket',
    name: 'Jute & Sisal',
    blurb: 'Natural bast fibre, flat-woven into breathable weaves that biodegrade at end of life.',
    specs: ['Biodegradable', 'Flatweave'],
    uses: 'Dhurries · Runners',
  },
  {
    kind: 'twill',
    name: 'Recycled PET',
    blurb: 'Bottle-flake yarn spun for outdoor life — UV-stable, quick-dry and hose-cleanable.',
    specs: ['UV-stable', 'Quick-dry'],
    uses: 'Outdoor rugs · Poufs',
  },
];

export default function MaterialLibrary() {
  const { openEnquiry } = useEnquiry();
  const gridRef = useRef(null);
  const [shown, setShown] = useState(false);

  useEffect(() => {
    const el = gridRef.current;
    if (!el) return undefined;
    const io = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setShown(true);
          io.disconnect();
        }
      },
      { threshold: 0.15 },
    );
    io.observe(el);
    return () => io.disconnect();
  }, []);

  return (
    <section id="materials" className="bg-white py-16 sm:py-20">
      <div className="container-x">
        <SectionHeading
          eyebrow="Material library"
          title="Four fibres, one standard"
          description="Traceable yarn, labelled swatches and lab data with every sample — so your compliance team signs off before the container loads."
        />

        <div ref={gridRef} className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {MATERIALS.map((m, i) => (
            <div
              key={m.name}
              className={`transition-all duration-700 ease-out ${shown ? 'translate-y-0 opacity-100' : 'translate-y-6 opacity-0'}`}
              style={{ transitionDelay: `${i * 90}ms` }}
            >
              <article className="card group flex h-full flex-col overflow-hidden transition duration-300 hover:-translate-y-1 hover:shadow-lg">
                <div className="relative h-32 overflow-hidden bg-blush">
                  <WeaveSwatch kind={m.kind} id={`weave-${m.kind}`} />
                  <div className="absolute inset-0 bg-gradient-to-t from-blush via-transparent to-transparent" aria-hidden="true" />
                  <span className="tabular absolute left-4 top-3 text-xs font-bold tracking-[0.18em] text-ruby">
                    {String(i + 1).padStart(2, '0')}
                  </span>
                </div>
                <div className="flex flex-1 flex-col p-6">
                  <h3 className="text-lg font-bold text-bordeaux">{m.name}</h3>
                  <p className="mt-2 text-sm leading-relaxed text-bordeaux/70">{m.blurb}</p>
                  <div className="mt-4 flex flex-wrap gap-2">
                    {m.specs.map((s) => (
                      <span key={s} className="pill font-semibold text-ruby">{s}</span>
                    ))}
                  </div>
                  <p className="mt-5 border-t border-bordeaux/10 pt-3 text-xs font-semibold uppercase tracking-[0.14em] text-ruby">
                    {m.uses}
                  </p>
                </div>
              </article>
            </div>
          ))}
        </div>

        <div className="mt-10 flex flex-col items-center justify-between gap-5 rounded-xl bg-blush p-6 sm:flex-row sm:p-7">
          <div>
            <p className="font-bold text-bordeaux">Swatch cards ship free with every sample request.</p>
            <p className="mt-1 text-sm text-bordeaux/70">
              Labelled by fibre, GSM and dye lot — couriered to your desk in 48 hours.
            </p>
          </div>
          <button onClick={() => openEnquiry()} className="btn-primary shrink-0">
            Request the swatch book
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden="true">
              <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
          </button>
        </div>
      </div>
    </section>
  );
}