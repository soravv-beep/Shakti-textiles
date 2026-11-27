import SectionHeading from '../components/ui/SectionHeading.jsx';
import Founders from '../components/home/Founders.jsx';
import StatStrip from '../components/home/StatStrip.jsx';
import ClosingCta from '../components/home/ClosingCta.jsx';
import { TestimonialCard } from '../components/home/Testimonials.jsx';
import { useSiteContent, useTestimonials } from '../lib/api.js';

/* Fallback = current copy; admin can override via Admin → Content → About page. */
const FALLBACK = {
  eyebrow: 'Welcome to Shakti Global Tex',
  title: 'We Weave What You Imagine',
  intro: 'At Shakti Global Tex, we bring craftsmanship, creativity, and comfort together to create high-quality home furnishing products. As a trusted manufacturer of rugs, carpets, cushions, throws, and bathmats, we combine traditional techniques with modern designs to enhance every living space.',
  craftedTitle: 'Crafted with care',
  craftedText: 'With a strong focus on quality, sustainability, and innovation, our collections are designed to meet the diverse needs of global markets. Every product is crafted with care, using premium materials and attention to detail to ensure lasting beauty and durability. Whether you are looking to elevate a cozy corner or transform an entire room, Shakti Global Tex is your reliable partner for stylish and functional home decor solutions.',
  values: [
    { title: 'Unmatched Quality', text: 'Every product is crafted with premium materials and attention to detail, ensuring durability and a refined finish.' },
    { title: 'Diverse Product Range', text: 'From rugs and carpets to cushions, throws and bathmats — a complete range of textile solutions to elevate any space.' },
    { title: 'Custom Designs', text: 'Every market is different. That is why we offer flexible, customizable designs to suit your unique needs and tastes.' },
    { title: 'Skilled Craftsmanship', text: 'Our experienced artisans bring traditional techniques and modern innovation together to create standout pieces.' },
    { title: 'Timely Delivery', text: 'We value your time. A streamlined production process and efficient logistics ensure timely delivery without compromising quality.' },
    { title: 'Sustainable Practices', text: 'We are committed to environmentally responsible manufacturing, using sustainable processes and ethical sourcing wherever possible.' },
  ],
};

export default function About() {
  const { data } = useSiteContent('about');
  const c = { ...FALLBACK, ...(data?.data || {}) };
  const { data: testimonialData, isLoading: testimonialsLoading } = useTestimonials();
  const quotes = testimonialData?.data ?? [];

  return (
    <div className="bg-blush">
      <div className="container-x py-14 sm:py-18">
        <SectionHeading
          eyebrow={c.eyebrow}
          title={c.title}
          description={c.intro}
        />

        <div id="facility" className="card mt-10 overflow-hidden">
          {c.image && (
            <img
              src={c.image}
              alt={c.craftedTitle || 'Our facility'}
              loading="lazy"
              className="h-64 w-full object-cover sm:h-80"
            />
          )}
          <div className="p-8">
            <h2 className="text-xl font-bold text-ruby">{c.craftedTitle}</h2>
            <p className="mt-3 text-sm leading-relaxed text-bordeaux/80">{c.craftedText}</p>
          </div>
        </div>

        <div id="clients" className="mt-16">
          <h2 className="text-2xl font-bold text-ruby">What buyers say</h2>
          <p className="mt-3 text-sm text-bordeaux/70">
            Full references and contactable buyers are shared during RFQ stage.
          </p>
          {testimonialsLoading ? (
            <div className="mt-8 grid gap-5 md:grid-cols-3">
              {[0, 1, 2].map((i) => <div key={i} className="h-64 animate-pulse rounded-xl bg-white/70" />)}
            </div>
          ) : (
            <div className="mt-8 grid gap-5 md:grid-cols-3">
              {quotes.slice(0, 3).map((t) => (
                <TestimonialCard key={t._id} t={t} />
              ))}
            </div>
          )}
        </div>
      </div>

      <div className="bg-white py-16">
        <div className="container-x">
          <SectionHeading eyebrow="Why choose Shakti Global Tex" title="Comfort, style and value that lasts" />
          <div className="mt-8 grid gap-5 md:grid-cols-3">
            {(c.values ?? []).map((v) => (
              <div key={v.title} className="rounded-xl border border-bordeaux/10 bg-blush p-6">
                <h3 className="font-bold text-bordeaux">{v.title}</h3>
                <p className="mt-2 text-sm leading-relaxed text-bordeaux/75">{v.text}</p>
              </div>
            ))}
          </div>
        </div>
      </div>

      <Founders people={c.founders} />
      <StatStrip />
      <ClosingCta />
    </div>
  );
}
