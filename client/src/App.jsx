import { useEffect } from 'react';
import { Routes, Route, useLocation } from 'react-router-dom';
import Navbar from './components/layout/Navbar.jsx';
import Footer from './components/layout/Footer.jsx';
import ChatWidget from './components/layout/ChatWidget.jsx';
import EnquiryModal from './components/enquiry/EnquiryModal.jsx';
import { ToastViewport } from './components/ui/Toast.jsx';
import Home from './pages/Home.jsx';
import Products from './pages/Products.jsx';
import ProductDetail from './pages/ProductDetail.jsx';
import About from './pages/About.jsx';
import Contact from './pages/Contact.jsx';
import NotFound from './pages/NotFound.jsx';
import AdminLogin from './pages/admin/AdminLogin.jsx';
import AdminLayout from './pages/admin/AdminLayout.jsx';
import AdminEnquiries from './pages/admin/AdminEnquiries.jsx';
import AdminContacts from './pages/admin/AdminContacts.jsx';
import AdminProducts from './pages/admin/AdminProducts.jsx';
import AdminTestimonials from './pages/admin/AdminTestimonials.jsx';
import AdminStats from './pages/admin/AdminStats.jsx';
import AdminCertificates from './pages/admin/AdminCertificates.jsx';
import AdminHero from './pages/admin/AdminHero.jsx';
import AdminIndustries from './pages/admin/AdminIndustries.jsx';
import AdminContent from './pages/admin/AdminContent.jsx';
import AdminAccounts from './pages/admin/AdminAccounts.jsx';

/* One index.html serves every route, so the browser tab, the search snippet
   and the canonical URL are set here instead of in the HTML file. */
const META = {
  '/': {
    title: 'Shakti Global Tex — Handcrafted Home Textiles | Rugs, Cushions, Throws & Bathmats',
    description:
      'Manufacturer and exporter of handcrafted home textiles — rugs and carpets, cushions, poufs, bathmats and throws. Buyers in 18+ countries, OEKO-TEX, GOTS & GRS certified.',
  },
  '/products': {
    title: 'Product catalogue — rugs, cushions, bathmats & throws | Shakti Global Tex',
    description:
      'Browse the Shakti Global Tex catalogue: hand-tufted and flatweave rugs, cushions, poufs, bathmats and throws with technical specifications and MOQs.',
  },
  '/about': {
    title: 'About Shakti Global Tex — home textile manufacturer in Panipat',
    description:
      'Panipat-based manufacturer and exporter of handcrafted home textiles, serving importers and retail brands in 18+ countries with certified production.',
  },
  '/contact': {
    title: 'Contact the export desk | Shakti Global Tex',
    description:
      'Talk to the Shakti Global Tex export desk about specifications, samples, certifications or a factory visit. Replies within 24 hours, Mon–Sat.',
  },
};

function setMeta(name, content) {
  let tag = document.head.querySelector(`meta[name="${name}"]`);
  if (!content) {
    if (tag) tag.remove();
    return;
  }
  if (!tag) {
    tag = document.createElement('meta');
    tag.setAttribute('name', name);
    document.head.appendChild(tag);
  }
  tag.setAttribute('content', content);
}

function RouteMeta() {
  const { pathname } = useLocation();
  useEffect(() => {
    const isAdmin = pathname.startsWith('/admin');
    const meta = META[pathname] || (pathname.startsWith('/products/') ? META['/products'] : null);
    document.title = isAdmin
      ? 'Admin console | Shakti Global Tex'
      : (meta?.title || 'Page not found | Shakti Global Tex');
    setMeta('description', isAdmin ? '' : (meta?.description || ''));
    setMeta('robots', meta && !isAdmin ? 'index, follow' : 'noindex, follow');
    let canonical = document.head.querySelector('link[rel="canonical"]');
    if (!canonical) {
      canonical = document.createElement('link');
      canonical.setAttribute('rel', 'canonical');
      document.head.appendChild(canonical);
    }
    canonical.setAttribute('href', `https://shaktiglobaltex.com${isAdmin ? '/admin' : pathname}`);
  }, [pathname]);
  return null;
}

function ScrollToTop() {
  const { pathname } = useLocation();
  useEffect(() => {
    // NOTE: braces zaroori hain — window.scrollTo() naye Chrome mein Promise
    // return karta hai; implicit return karne pe React "destroy is not a
    // function" throw karta hai (useEffect cleanup must be a function).
    window.scrollTo(0, 0);
  }, [pathname]);
  return null;
}

export default function App() {
  const { pathname } = useLocation();
  const isAdmin = pathname.startsWith('/admin');

  if (isAdmin) {
    return (
      <div className="min-h-screen bg-blush">
        <ScrollToTop />
        <RouteMeta />
        <Routes>
          {/* One /admin branch: index = login, everything else sits behind
              AdminLayout's session guard. */}
          <Route path="/admin">
            <Route index element={<AdminLogin />} />
            <Route element={<AdminLayout />}>
              <Route path="enquiries" element={<AdminEnquiries />} />
              <Route path="contacts" element={<AdminContacts />} />
              <Route path="products" element={<AdminProducts />} />
              <Route path="testimonials" element={<AdminTestimonials />} />
              <Route path="stats" element={<AdminStats />} />
              <Route path="certificates" element={<AdminCertificates />} />
              <Route path="hero" element={<AdminHero />} />
              <Route path="industries" element={<AdminIndustries />} />
              <Route path="content" element={<AdminContent />} />
              <Route path="accounts" element={<AdminAccounts />} />
            </Route>
          </Route>
          <Route path="*" element={<NotFound />} />
        </Routes>
        <ToastViewport />
      </div>
    );
  }

  return (
    <div className="flex min-h-screen flex-col bg-blush">
      <ScrollToTop />
      <RouteMeta />
      <Navbar />
      <main className="flex-1">
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/products" element={<Products />} />
          <Route path="/products/:slug" element={<ProductDetail />} />
          <Route path="/about" element={<About />} />
          <Route path="/contact" element={<Contact />} />
          <Route path="*" element={<NotFound />} />
        </Routes>
      </main>
      <Footer />
      <ChatWidget />
      <EnquiryModal />
      <ToastViewport />
    </div>
  );
}
