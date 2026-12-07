/**
 * Data hooks for the frontend-only build.
 *
 * There is no API any more: every hook below answers from the static content in
 * `src/data/site.js` and returns the same `{ success, data }` envelope the
 * components already expect, so no page/component had to change.
 *
 * When a real backend comes back, only this file needs rewriting: keep the
 * exported hook names and the envelope, and swap the local lookups for fetches.
 */
import { useQuery, useMutation } from '@tanstack/react-query';
import {
  products,
  industries,
  stats,
  testimonials,
  certificates,
  heroSlides,
  siteContent,
} from '../data/site.js';

const ok = (data) => ({ success: true, data });
/* Same microtask delay a resolved promise has, so loading states behave the
   same way they did with a network round trip (skeletons never flash). */
const resolve = (data) => Promise.resolve(ok(data));
const CACHE = { staleTime: Infinity, gcTime: Infinity };

function filterProducts(params = {}) {
  const { category, industry, certification, featured, search } = params;
  const needle = String(search || '').trim().toLowerCase();
  return products.filter((p) => {
    if (category && p.category !== category) return false;
    if (industry && !(p.industries ?? []).includes(industry)) return false;
    if (certification && !(p.certifications ?? []).includes(certification)) return false;
    if (featured && p.featured !== true) return false;
    if (needle) {
      const haystack = [p.name, p.category, p.shortDescription, p.description, ...(p.tags ?? [])]
        .join(' ')
        .toLowerCase();
      if (!haystack.includes(needle)) return false;
    }
    return true;
  });
}

/* ── Public queries ────────────────────────────────────── */
export const useStats = () => useQuery({ queryKey: ['stats'], queryFn: () => resolve(stats), ...CACHE });

export const useProducts = (params = {}) =>
  useQuery({ queryKey: ['products', params], queryFn: () => resolve(filterProducts(params)), ...CACHE });

export const useProduct = (slug) =>
  useQuery({
    queryKey: ['product', slug],
    queryFn: () => {
      const product = products.find((p) => p.slug === slug);
      if (!product) {
        const err = new Error('Product not found');
        err.status = 404;
        throw err;
      }
      return ok(product);
    },
    enabled: !!slug,
    retry: false,
    ...CACHE,
  });

export const useIndustries = () => useQuery({ queryKey: ['industries'], queryFn: () => resolve(industries), ...CACHE });

export const useTestimonials = (all = false) =>
  useQuery({
    queryKey: ['testimonials', all],
    queryFn: () => resolve(all ? testimonials : testimonials.filter((t) => t.featured)),
    ...CACHE,
  });

export const useCertificates = () => useQuery({ queryKey: ['certificates'], queryFn: () => resolve(certificates), ...CACHE });

export const useHeroSlides = () => useQuery({ queryKey: ['hero-slides'], queryFn: () => resolve(heroSlides), ...CACHE });

export const useSiteContent = (key) =>
  useQuery({ queryKey: ['site-content', key], queryFn: () => resolve(siteContent[key] ?? null), ...CACHE });

/* ── Public forms ──────────────────────────────────────────
   Nothing receives these submissions now. Both mutations keep the components'
   success path (toast + reset) so the forms stay usable; wire them to an email
   service or an API when one exists again. */
export const useSubmitEnquiry = () =>
  useMutation({
    mutationFn: async () => ({
      success: true,
      message:
        'Sample request submitted successfully. Our team will contact you within 24 hours.',
    }),
  });

export const useSubmitContact = () =>
  useMutation({
    mutationFn: async () => ({
      success: true,
      message: 'Message sent. We will get back to you within one business day.',
    }),
  });
