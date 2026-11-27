import { Link } from 'react-router-dom';
import SectionHeading from '../ui/SectionHeading.jsx';
import { useSiteContent } from '../../lib/api.js';

/* Fallback = current copy; admin can override via Admin → Content. */
const FALLBACK = {
  eyebrow: 'Welcome to Shakti Global Tex',
  title: 'We Weave What You Imagine',
  paragraphs: [
    'At Shakti Global Tex, we bring craftsmanship, creativity, and comfort together to create high-quality home furnishing products. As a trusted manufacturer of rugs, carpets, cushions, throws, and bathmats, we combine traditional techniques with modern designs to enhance every living space.',
    'With a strong focus on quality, sustainability, and innovation, our collections are designed to meet the diverse needs of global markets. Every product is crafted with care, using premium materials and attention to detail to ensure lasting beauty and durability.',
    'Whether you are looking to elevate a cozy corner or transform an entire room, Shakti Global Tex is your reliable partner for stylish and functional home decor solutions.',
  ],
  ctaLabel: 'More About Us',
  ctaTo: '/about',
  image: '',
  active: true,
};

export default function Welcome() {
  const { data } = useSiteContent('welcome');
  const c = { ...FALLBACK, ...(data?.data || {}) };
  if (c.active === false) return null;

  const hasImage = Boolean(c.image);

  return (
    <section className="bg-blush py-16 sm:py-20">
      <div className={`container-x ${hasImage ? 'max-w-6xl' : 'max-w-3xl'}`}>
        <div className={hasImage ? 'grid items-center gap-10 lg:grid-cols-2' : ''}>
          <div>
            <SectionHeading center={!hasImage} eyebrow={c.eyebrow} title={c.title} />
            <div className={`mt-8 space-y-4 text-base leading-relaxed text-bordeaux/85 ${hasImage ? '' : 'text-center'}`}>
              {(c.paragraphs ?? []).filter(Boolean).map((p, i) => <p key={i}>{p}</p>)}
            </div>
            {c.ctaLabel && (
              <p className={`mt-9 ${hasImage ? '' : 'text-center'}`}>
                <Link to={c.ctaTo || '/about'} className="btn-primary">{c.ctaLabel}</Link>
              </p>
            )}
          </div>

          {hasImage && (
            <div className="overflow-hidden rounded-2xl border border-bordeaux/10 bg-white">
              <img
                src={c.image}
                alt={c.imageAlt || c.title || 'Shakti Global Tex'}
                loading="lazy"
                className="h-72 w-full object-cover sm:h-96"
              />
            </div>
          )}
        </div>
      </div>
    </section>
  );
}
