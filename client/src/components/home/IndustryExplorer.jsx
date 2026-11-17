import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import SectionHeading from '../ui/SectionHeading.jsx';
import { useIndustries, useProducts } from '../../lib/api.js';
import { useEnquiry } from '../../context/EnquiryContext.jsx';

/* Application text → product categories it implies. This keeps the third
   level wired to real catalogue items instead of being a text-only list. */
const CATEGORY_HINTS = {
  Bathmat: ['bath', 'mat', 'shower', 'waffle', 'anti-slip', 'tub'],
  Pillow: ['cushion', 'pillow', 'lumbar'],
  Pouf: ['pouf', 'ottoman', 'seating', 'stool'],
  'Rug And Carpets': ['rug', 'runner', 'carpet', 'dhurrie', 'flatweave', 'shaggy', 'floor'],
  Throw: ['throw', 'blanket', 'bedspread', 'bedding'],
};

function categoriesFor(text) {
  const t = String(text || '').toLowerCase();
  if (!t) return [];
  return Object.entries(CATEGORY_HINTS)
    .filter(([, words]) => words.some((w) => t.includes(w)))
    .map(([cat]) => cat);
}

export default function IndustryExplorer() {
  const { data: industriesResp, isLoading } = useIndustries();
  const { data: productsResp } = useProducts();
  const { openEnquiry } = useEnquiry();

  const industries = industriesResp?.data ?? [];
  const products = productsResp?.data ?? [];

  const [activeIndustry, setActiveIndustry] = useState(null);
  const [activeSub, setActiveSub] = useState(null);
  const [activeApp, setActiveApp] = useState(null);

  /* The first industry and its first segment are open by default, so the
     section is interactive and shows real products without a click. */
  const current = industries.find((i) => i.name === activeIndustry) || industries[0] || null;
  const subs = current?.subIndustries ?? [];
  const currentSub = subs.find((s) => s.name === activeSub) || subs[0] || null;

  const industryProducts = useMemo(
    () => products.filter((p) => (p.industries ?? []).includes(current?.name)),
    [products, current],
  );

  /* Selected application wins; otherwise the whole segment decides which
     product categories are relevant. No hint = show the full industry set. */
  const matchedCategories = useMemo(() => {
    if (activeApp) return categoriesFor(activeApp);
    if (!currentSub) return [];
    const source = [currentSub.name, ...(currentSub.applications ?? []).map((a) => `${a.name} ${a.note || ''}`)].join(' ');
    return categoriesFor(source);
  }, [activeApp, currentSub]);

  /* If a narrow filter leaves nothing (e.g. a wholesale-only segment with no
     bathmats in that pool), fall back to the industry's full range rather
     than showing an empty panel. */
  const matching = useMemo(() => {
    if (!matchedCategories.length) return industryProducts;
    const filtered = industryProducts.filter((p) => matchedCategories.includes(p.category));
    return filtered.length ? filtered : industryProducts;
  }, [industryProducts, matchedCategories]);
  const shown = matching.slice(0, 4);

  function selectIndustry(name) {
    setActiveIndustry(name === current?.name && activeIndustry === name ? null : name);
    setActiveSub(null);
    setActiveApp(null);
  }
  function selectSub(name) {
    setActiveSub(name);
    setActiveApp(null);
  }

  return (
    <section className="bg-blush py-16 sm:py-20">
      <div className="container-x">
        <SectionHeading
          eyebrow="Industries & applications"
          title="Where our textiles end up"
          description="Pick an industry, then a segment — the exact products we produce for it appear alongside the application list."
        />

        {isLoading && <div className="mt-10 h-48 animate-pulse rounded-xl bg-white/70" />}

        <div className="mt-8 grid gap-4 lg:grid-cols-12">
          {/* Level 1: industries */}
          <div className="flex flex-wrap gap-2 lg:col-span-4 lg:flex-col">
            {industries.map((ind) => {
              const active = current?.name === ind.name;
              const count = products.filter((p) => (p.industries ?? []).includes(ind.name)).length;
              return (
                <button
                  key={ind.name}
                  onClick={() => selectIndustry(ind.name)}
                  aria-pressed={active}
                  className={`rounded-lg border px-4 py-3 text-left text-sm font-semibold transition-colors ${
                    active
                      ? 'border-ruby bg-ruby text-white'
                      : 'border-bordeaux/25 bg-white text-bordeaux hover:border-ruby hover:text-ruby'
                  }`}
                >
                  {ind.name}
                  <span className={`block text-xs font-normal ${active ? 'text-blush/80' : 'text-bordeaux/50'}`}>
                    {ind.subIndustries?.length ?? 0} segments · {count} products
                  </span>
                </button>
              );
            })}
          </div>

          {/* Levels 2 + 3 + real products */}
          <div className="lg:col-span-8">
            {!current && (
              <div className="card flex h-full min-h-48 items-center justify-center p-8 text-center">
                <p className="text-sm text-bordeaux/60">Select an industry to explore applications.</p>
              </div>
            )}

            {current && (
              <div className="space-y-4">
                <p className="text-sm leading-relaxed text-bordeaux/80">{current.description}</p>

                {/* Level 2: segments (chips) */}
                <div className="flex flex-wrap gap-2">
                  {subs.map((sub) => {
                    const active = currentSub?.name === sub.name;
                    return (
                      <button
                        key={sub.name}
                        onClick={() => selectSub(sub.name)}
                        aria-pressed={active}
                        className={`rounded-lg border px-3.5 py-2 text-left text-sm font-semibold transition-colors ${
                          active
                            ? 'border-ruby bg-ruby text-white'
                            : 'border-bordeaux/20 bg-white text-bordeaux hover:border-ruby hover:text-ruby'
                        }`}
                      >
                        {sub.name}
                        <span className={`ml-1.5 text-xs font-normal ${active ? 'text-blush/80' : 'text-bordeaux/50'}`}>
                          {sub.applications?.length ?? 0}
                        </span>
                      </button>
                    );
                  })}
                </div>

                {/* Level 3: applications → filter the products below */}
                {currentSub && (
                  <div className="flex flex-wrap items-center gap-2 border-t border-bordeaux/10 pt-3">
                    <span className="text-[11px] font-semibold uppercase tracking-[0.14em] text-bordeaux/50">
                      Applications
                    </span>
                    {currentSub.applications?.map((app) => {
                      const active = activeApp === app.name;
                      return (
                        <button
                          key={app.name}
                          onClick={() => setActiveApp(active ? null : app.name)}
                          aria-pressed={active}
                          title={app.note || undefined}
                          className={`rounded-full px-3 py-1 text-xs font-medium transition-colors ${
                            active
                              ? 'bg-bordeaux text-blush'
                              : 'bg-white text-bordeaux/80 hover:bg-ruby hover:text-white'
                          }`}
                        >
                          {app.name}
                        </button>
                      );
                    })}
                    {activeApp && (
                      <button onClick={() => setActiveApp(null)} className="text-xs font-semibold text-ruby underline underline-offset-2">
                        Show all
                      </button>
                    )}
                  </div>
                )}

                {/* Real products for the current selection */}
                <div className="flex flex-wrap items-baseline justify-between gap-2 pt-1">
                  <h3 className="text-sm font-bold text-bordeaux">
                    {activeApp || currentSub?.name || current.name}
                    <span className="ml-2 font-normal text-bordeaux/50">
                      {matching.length} product{matching.length === 1 ? '' : 's'}
                    </span>
                  </h3>
                  <Link
                    to={`/products?industry=${encodeURIComponent(current.name)}`}
                    className="text-xs font-semibold text-ruby underline decoration-crimson/50 decoration-2 underline-offset-4 hover:decoration-crimson"
                  >
                    Browse the full range →
                  </Link>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                  {shown.map((p) => (
                    <div key={p.slug} className="card flex gap-3 p-2.5 transition-colors hover:border-ruby/40">
                      <Link to={`/products/${p.slug}`} className="group flex min-w-0 flex-1 gap-3">
                        {p.image ? (
                          <img src={p.image} alt={p.name} loading="lazy" className="h-20 w-20 shrink-0 rounded-lg object-cover" />
                        ) : (
                          <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-ruby to-bordeaux text-[9px] font-semibold uppercase tracking-wide text-blush/85">
                            {p.category}
                          </div>
                        )}
                        <div className="min-w-0">
                          <p className="text-[10px] font-semibold uppercase tracking-[0.14em] text-ruby">{p.category}</p>
                          <p className="truncate text-sm font-bold text-bordeaux group-hover:text-ruby">{p.name}</p>
                          <p className="mt-0.5 line-clamp-2 text-xs leading-relaxed text-bordeaux/60">
                            {p.minOrderQty || 'MOQ on request'}
                          </p>
                        </div>
                      </Link>
                      <button
                        onClick={() => openEnquiry(p.slug)}
                        className="shrink-0 self-center rounded-lg border border-ruby/30 px-2.5 py-1.5 text-[11px] font-semibold text-ruby transition-colors hover:bg-ruby hover:text-white"
                      >
                        Sample
                      </button>
                    </div>
                  ))}
                </div>

                {!shown.length && (
                  <p className="rounded-xl border border-bordeaux/10 bg-white px-4 py-6 text-center text-sm text-bordeaux/60">
                    No catalogue item mapped to this selection yet —{' '}
                    <Link to={`/products?industry=${encodeURIComponent(current.name)}`} className="font-semibold text-ruby underline underline-offset-2">
                      see everything we make for {current.name}
                    </Link>
                    .
                  </p>
                )}

                {matching.length > shown.length && (
                  <p className="text-xs text-bordeaux/50">
                    Showing {shown.length} of {matching.length} —{' '}
                    <Link to={`/products?industry=${encodeURIComponent(current.name)}`} className="font-semibold text-ruby hover:underline">
                      view all
                    </Link>
                  </p>
                )}
              </div>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}
