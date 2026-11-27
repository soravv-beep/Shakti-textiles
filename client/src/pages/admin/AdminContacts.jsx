import { useMemo, useState } from 'react';
import { useAdminContacts, useDeleteContact } from '../../lib/api.js';
import { useToast } from '../../components/ui/Toast.jsx';

export default function AdminContacts() {
  const { data, isLoading, isError } = useAdminContacts();
  const remove = useDeleteContact();
  const toast = useToast();
  const [q, setQ] = useState('');
  const [openId, setOpenId] = useState(null);

  const contacts = data?.data ?? [];
  const filtered = useMemo(() => {
    const term = q.trim().toLowerCase();
    if (!term) return contacts;
    return contacts.filter((c) =>
      [c.name, c.email, c.company, c.message].some((v) => String(v || '').toLowerCase().includes(term)),
    );
  }, [contacts, q]);

  return (
    <div>
      <h1 className="text-2xl font-bold text-ruby">Contact messages</h1>
      <p className="mt-1 text-sm text-bordeaux/70">
        Everything sent through the website’s Contact form, newest first.
      </p>

      <div className="mt-6 flex flex-wrap items-center gap-2">
        <span className="rounded-full bg-white px-3 py-1 text-xs font-semibold text-bordeaux">
          {contacts.length} message{contacts.length === 1 ? '' : 's'}
        </span>
        <input
          className="field-input ml-auto max-w-xs"
          placeholder="Search name, email, company, text…"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          aria-label="Search contact messages"
        />
      </div>

      {isLoading && <div className="mt-8 h-40 animate-pulse rounded-xl bg-white/70" />}
      {isError && (
        <p className="mt-8 rounded-xl border border-crimson/30 bg-white px-4 py-3 text-sm text-crimson">
          Could not load messages — please refresh to retry.
        </p>
      )}

      <div className="mt-6 space-y-3">
        {filtered.map((c) => (
          <div key={c._id} className="card overflow-hidden">
            <button
              className="flex w-full flex-wrap items-center gap-x-4 gap-y-1 px-5 py-4 text-left hover:bg-blush/40"
              onClick={() => setOpenId(openId === c._id ? null : c._id)}
              aria-expanded={openId === c._id}
            >
              <span className="font-semibold text-bordeaux">{c.name}</span>
              <span className="text-sm text-bordeaux/60">{c.company || '—'}</span>
              <span className="text-xs text-bordeaux/50">{c.email}</span>
              <span className="ml-auto text-xs text-bordeaux/50 tabular">
                {c.createdAt
                  ? new Date(c.createdAt).toLocaleString('en-GB', { dateStyle: 'medium', timeStyle: 'short' })
                  : ''}
              </span>
            </button>
            {openId === c._id && (
              <div className="border-t border-bordeaux/10 bg-white px-5 py-4 text-sm">
                <p className="whitespace-pre-line leading-relaxed text-bordeaux">{c.message}</p>
                <div className="mt-4 flex flex-wrap items-center gap-4">
                  <a href={`mailto:${c.email}`} className="font-semibold text-ruby hover:underline">
                    Reply by email →
                  </a>
                  {c.company && <span className="text-xs text-bordeaux/50">Company: {c.company}</span>}
                  <button
                    type="button"
                    onClick={() => {
                      if (window.confirm(`Delete the message from “${c.name}”? This cannot be undone.`)) {
                        remove.mutate(c._id, {
                          onSuccess: () => toast.success('Message deleted.'),
                          onError: (e) => toast.error(e.message || 'Delete failed.'),
                        });
                      }
                    }}
                    className="ml-auto text-xs font-semibold text-crimson hover:underline"
                  >
                    Delete
                  </button>
                </div>
              </div>
            )}
          </div>
        ))}
        {!isLoading && !isError && !filtered.length && (
          <p className="card px-5 py-8 text-center text-sm text-bordeaux/60">
            {contacts.length ? 'No messages match this search.' : 'No contact messages yet.'}
          </p>
        )}
      </div>
    </div>
  );
}
