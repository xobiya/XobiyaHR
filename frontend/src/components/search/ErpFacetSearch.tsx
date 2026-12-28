import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Bookmark,
  ChevronDown,
  Filter,
  Layers,
  Plus,
  Search,
  Share2,
  Star,
  Trash2,
  Users,
  X,
} from 'lucide-react';
import { cn } from '../../lib/utils';
import type {
  CustomFilterRule,
  ErpSearchConfig,
  FacetChip,
  FilterChip,
  FilterOperator,
  GroupChip,
  MatchMode,
  SavedFavorite,
} from './types';

interface ErpFacetSearchProps {
  config: ErpSearchConfig;
  chips: FacetChip[];
  onChipsChange: (next: FacetChip[]) => void;
  customRules: CustomFilterRule[];
  onCustomRulesChange: (next: CustomFilterRule[]) => void;
  matchMode: MatchMode;
  onMatchModeChange: (next: MatchMode) => void;
}

const STORAGE_PREFIX = 'xobiya_search_favorites_';

export default function ErpFacetSearch({
  config,
  chips,
  onChipsChange,
  customRules,
  onCustomRulesChange,
  matchMode,
  onMatchModeChange,
}: ErpFacetSearchProps) {
  const inputId = useId();
  const listboxId = useId();
  const containerRef = useRef<HTMLDivElement | null>(null);
  const inputRef = useRef<HTMLInputElement | null>(null);
  const [searchParams, setSearchParams] = useSearchParams();

  const [open, setOpen] = useState(false);
  const [inputValue, setInputValue] = useState('');
  const [debouncedQuery, setDebouncedQuery] = useState('');
  const [activeSuggestionIdx, setActiveSuggestionIdx] = useState(0);
  const [favName, setFavName] = useState('');
  const [favShared, setFavShared] = useState(false);
  const [favorites, setFavorites] = useState<SavedFavorite[]>(() => {
    try {
      const raw = localStorage.getItem(`${STORAGE_PREFIX}${config.moduleId}`);
      return raw ? JSON.parse(raw) : [];
    } catch {
      return [];
    }
  });

  // Restore search state from URL on initial mount
  useEffect(() => {
    const encoded = searchParams.get(`${config.moduleId}_q`);
    if (encoded) {
      try {
        const parsed = JSON.parse(decodeURIComponent(encoded));
        if (Array.isArray(parsed)) onChipsChange(parsed);
      } catch {
        // Ignore malformed URL parameter
      }
    }
  }, []);

  // Persist chips in URL so search state is shareable
  useEffect(() => {
    const paramKey = `${config.moduleId}_q`;
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        if (chips.length > 0) next.set(paramKey, encodeURIComponent(JSON.stringify(chips)));
        else next.delete(paramKey);
        return next;
      },
      { replace: true }
    );
  }, [chips, config.moduleId, setSearchParams]);

  // Debounce typing suggestions by 250ms
  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedQuery(inputValue.trim()), 250);
    return () => window.clearTimeout(timer);
  }, [inputValue]);

  // Close dropdown on outside click
  useEffect(() => {
    const onDocClick = (e: MouseEvent) => {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener('mousedown', onDocClick);
    return () => document.removeEventListener('mousedown', onDocClick);
  }, []);

  const suggestions = useMemo(() => {
    if (!debouncedQuery) return [];
    return config.fields.map((field) => ({
      field: field.id,
      fieldLabel: field.label,
      value: debouncedQuery,
      display: `Search ${field.label} for: "${debouncedQuery}"`,
    }));
  }, [debouncedQuery, config.fields]);

  const addFilterValue = (field: string, fieldLabel: string, operator: FilterOperator, value: string, label?: string) => {
    const existingIdx = chips.findIndex(
      (c): c is FilterChip => c.kind === 'filter' && c.field === field && c.operator === operator
    );

    if (existingIdx >= 0) {
      const existing = chips[existingIdx] as FilterChip;
      if (existing.values.includes(value)) return;
      const updated = [...chips];
      updated[existingIdx] = { ...existing, values: [...existing.values, value] };
      onChipsChange(updated);
    } else {
      onChipsChange([
        ...chips,
        {
          kind: 'filter',
          id: `f-${field}-${Date.now()}`,
          field,
          fieldLabel,
          operator,
          values: [value],
          label,
        },
      ]);
    }
    setInputValue('');
    setDebouncedQuery('');
    setActiveSuggestionIdx(0);
  };

  const toggleGroupBy = (field: string, label: string) => {
    const exists = chips.some((c): c is GroupChip => c.kind === 'group' && c.field === field);
    if (exists) {
      onChipsChange(chips.filter((c) => !(c.kind === 'group' && c.field === field)));
    } else {
      onChipsChange([...chips, { kind: 'group', id: `g-${field}`, field, label }]);
    }
  };

  const removeChip = (id: string) => {
    onChipsChange(chips.filter((c) => c.id !== id));
  };

  const saveFavorites = (next: SavedFavorite[]) => {
    setFavorites(next);
    try {
      localStorage.setItem(`${STORAGE_PREFIX}${config.moduleId}`, JSON.stringify(next));
    } catch {
      // Ignore storage quota errors
    }
  };

  const handleSaveFavorite = () => {
    const trimmed = favName.trim();
    if (!trimmed) return;
    const newFav: SavedFavorite = {
      id: `fav-${Date.now()}`,
      name: trimmed,
      chips: chips.filter((c) => c.kind !== 'favorite'),
      matchMode,
      isDefault: false,
      shared: favShared,
    };
    saveFavorites([...favorites, newFav]);
    setFavName('');
    setFavShared(false);
  };

  const applyFavorite = (fav: SavedFavorite) => {
    onMatchModeChange(fav.matchMode);
    onChipsChange([
      ...fav.chips,
      { kind: 'favorite', id: `fav-chip-${fav.id}`, name: fav.name },
    ]);
    setOpen(false);
  };

  const toggleDefaultFavorite = (id: string) => {
    saveFavorites(favorites.map((f) => ({ ...f, isDefault: f.id === id ? !f.isDefault : false })));
  };

  const deleteFavorite = (id: string) => {
    saveFavorites(favorites.filter((f) => f.id !== id));
  };

  const addCustomRule = () => {
    const firstField = config.fields[0]?.id ?? 'customer';
    onCustomRulesChange([
      ...customRules,
      { id: `cr-${Date.now()}`, field: firstField, operator: 'contains', value: '' },
    ]);
  };

  const handleKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Escape') {
      setOpen(false);
      return;
    }
    if (e.key === 'Backspace' && inputValue === '' && chips.length > 0) {
      e.preventDefault();
      onChipsChange(chips.slice(0, -1));
      return;
    }
    if (e.key === 'ArrowDown' && suggestions.length > 0) {
      e.preventDefault();
      setOpen(true);
      setActiveSuggestionIdx((i) => (i + 1) % suggestions.length);
      return;
    }
    if (e.key === 'ArrowUp' && suggestions.length > 0) {
      e.preventDefault();
      setOpen(true);
      setActiveSuggestionIdx((i) => (i - 1 + suggestions.length) % suggestions.length);
      return;
    }
    if (e.key === 'Enter' && suggestions.length > 0) {
      e.preventDefault();
      const chosen = suggestions[activeSuggestionIdx] ?? suggestions[0];
      addFilterValue(chosen.field, chosen.fieldLabel, 'contains', chosen.value);
    }
  };

  return (
    <div ref={containerRef} className="relative w-full">
      {/* 40px height, 10px radius, subtle border, indigo focus ring */}
      <div
        onClick={() => {
          setOpen(true);
          inputRef.current?.focus();
        }}
        className={cn(
          'flex min-h-[40px] flex-wrap items-center gap-1.5 rounded-[10px] border border-slate-200 bg-white px-2.5 py-1 text-sm transition-all dark:border-slate-700 dark:bg-slate-900',
          open && 'border-[#4F46E5] ring-2 ring-[#4F46E5]/20'
        )}
      >
        <Search className="h-4 w-4 shrink-0 text-slate-400" />

        {chips.map((chip) => {
          if (chip.kind === 'filter') {
            return (
              <span
                key={chip.id}
                className="inline-flex items-center gap-1 rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-800 dark:border-indigo-800 dark:bg-indigo-950/70 dark:text-indigo-200"
              >
                <Filter className="h-3 w-3 shrink-0" />
                <span className="font-semibold">{chip.fieldLabel}:</span>
                <span>{chip.values.join(' OR ')}</span>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    removeChip(chip.id);
                  }}
                  aria-label={`Remove filter ${chip.fieldLabel}`}
                  className="ml-0.5 rounded hover:bg-indigo-200/60 dark:hover:bg-indigo-900 cursor-pointer"
                >
                  <X className="h-3 w-3" />
                </button>
              </span>
            );
          }

          if (chip.kind === 'group') {
            return (
              <span
                key={chip.id}
                className="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200"
              >
                <Layers className="h-3 w-3 shrink-0" />
                <span>{chip.label}</span>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    removeChip(chip.id);
                  }}
                  aria-label={`Remove group by ${chip.label}`}
                  className="ml-0.5 rounded hover:bg-emerald-200/60 dark:hover:bg-emerald-900 cursor-pointer"
                >
                  <X className="h-3 w-3" />
                </button>
              </span>
            );
          }

          return (
            <span
              key={chip.id}
              className="inline-flex items-center gap-1 rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:border-amber-800 dark:bg-amber-950/70 dark:text-amber-200"
            >
              <Bookmark className="h-3 w-3 shrink-0" />
              <span>{chip.name}</span>
              <button
                type="button"
                onClick={(e) => {
                  e.stopPropagation();
                  removeChip(chip.id);
                }}
                aria-label={`Remove favorite ${chip.name}`}
                className="ml-0.5 rounded hover:bg-amber-200/60 dark:hover:bg-amber-900 cursor-pointer"
              >
                <X className="h-3 w-3" />
              </button>
            </span>
          );
        })}

        <input
          id={inputId}
          ref={inputRef}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-controls={listboxId}
          aria-autocomplete="list"
          value={inputValue}
          onFocus={() => setOpen(true)}
          onChange={(e) => {
            setInputValue(e.target.value);
            setOpen(true);
            setActiveSuggestionIdx(0);
          }}
          onKeyDown={handleKeyDown}
          placeholder={chips.length === 0 ? config.placeholder ?? 'Search...' : ''}
          className="min-w-[120px] flex-1 bg-transparent text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none dark:text-white"
        />

        <button
          type="button"
          onClick={(e) => {
            e.stopPropagation();
            setOpen((v) => !v);
          }}
          aria-label="Toggle search filters"
          className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 cursor-pointer"
        >
          <ChevronDown className={cn('h-4 w-4 transition-transform', open && 'rotate-180')} />
        </button>
      </div>

      {/* Dropdown (Desktop) / Full-screen Bottom Sheet (Mobile) */}
      {open && (
        <div
          id={listboxId}
          role="listbox"
          className="fixed inset-x-0 bottom-0 top-14 z-50 flex flex-col overflow-y-auto rounded-t-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900 sm:absolute sm:inset-auto sm:left-0 sm:right-0 sm:top-[calc(100%+6px)] sm:max-h-[480px] sm:rounded-xl"
        >
          {/* Mobile sheet header */}
          <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3 dark:border-slate-800 sm:hidden">
            <span className="text-sm font-bold text-slate-900 dark:text-white">Search &amp; Filters</span>
            <button type="button" onClick={() => setOpen(false)} className="rounded p-1.5 text-slate-500">
              <X className="h-4 w-4" />
            </button>
          </div>

          {/* Typing Suggestions */}
          {suggestions.length > 0 && (
            <div className="border-b border-slate-200 p-2 dark:border-slate-800">
              {suggestions.map((s, idx) => (
                <button
                  key={s.field}
                  type="button"
                  role="option"
                  aria-selected={idx === activeSuggestionIdx}
                  onClick={() => addFilterValue(s.field, s.fieldLabel, 'contains', s.value)}
                  className={cn(
                    'flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs transition-colors cursor-pointer',
                    idx === activeSuggestionIdx
                      ? 'bg-indigo-50 text-indigo-700 font-semibold dark:bg-indigo-950/60 dark:text-indigo-200'
                      : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800'
                  )}
                >
                  <Search className="h-3.5 w-3.5 shrink-0" />
                  <span>{s.display}</span>
                </button>
              ))}
            </div>
          )}

          {/* 3-Column Panel: Filters | Group By | Favorites */}
          <div className="grid flex-1 grid-cols-1 divide-y divide-slate-200 dark:divide-slate-800 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
            {/* Column 1: Filters + Custom Rule Builder */}
            <div className="space-y-3 p-4">
              <h3 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                <Filter className="h-3.5 w-3.5" /> Filters
              </h3>
              <div className="space-y-1">
                {config.filters.map((preset) => (
                  <button
                    key={preset.id}
                    type="button"
                    onClick={() =>
                      addFilterValue(
                        preset.field,
                        preset.category === 'date' ? 'Date' : preset.field,
                        preset.operator,
                        String(preset.value),
                        preset.label
                      )
                    }
                    className="flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left text-xs text-slate-700 hover:bg-indigo-50 hover:text-indigo-700 dark:text-slate-300 dark:hover:bg-indigo-950/50 cursor-pointer"
                  >
                    <span>{preset.label}</span>
                  </button>
                ))}
              </div>

              <div className="border-t border-slate-100 pt-3 dark:border-slate-800">
                <div className="mb-2 flex items-center justify-between">
                  <span className="text-[11px] font-semibold text-slate-500">Custom Filter</span>
                  <select
                    value={matchMode}
                    onChange={(e) => onMatchModeChange(e.target.value as MatchMode)}
                    className="rounded border border-slate-200 bg-transparent px-1.5 py-0.5 text-[11px] dark:border-slate-700"
                  >
                    <option value="all">Match all</option>
                    <option value="any">Match any</option>
                  </select>
                </div>
                <div className="space-y-1.5">
                  {customRules.map((rule) => (
                    <div key={rule.id} className="flex items-center gap-1">
                      <select
                        value={rule.field}
                        onChange={(e) =>
                          onCustomRulesChange(
                            customRules.map((r) => (r.id === rule.id ? { ...r, field: e.target.value } : r))
                          )
                        }
                        className="h-7 rounded border border-slate-200 bg-white px-1 text-[11px] dark:border-slate-700 dark:bg-slate-800"
                      >
                        {config.fields.map((f) => (
                          <option key={f.id} value={f.id}>{f.label}</option>
                        ))}
                      </select>
                      <select
                        value={rule.operator}
                        onChange={(e) =>
                          onCustomRulesChange(
                            customRules.map((r) => (r.id === rule.id ? { ...r, operator: e.target.value as FilterOperator } : r))
                          )
                        }
                        className="h-7 rounded border border-slate-200 bg-white px-1 text-[11px] dark:border-slate-700 dark:bg-slate-800"
                      >
                        <option value="contains">contains</option>
                        <option value="eq">=</option>
                        <option value="neq">!=</option>
                        <option value="gt">&gt;</option>
                        <option value="lt">&lt;</option>
                      </select>
                      <input
                        value={rule.value}
                        onChange={(e) =>
                          onCustomRulesChange(
                            customRules.map((r) => (r.id === rule.id ? { ...r, value: e.target.value } : r))
                          )
                        }
                        placeholder="value"
                        className="h-7 min-w-0 flex-1 rounded border border-slate-200 px-1.5 text-[11px] dark:border-slate-700 dark:bg-slate-800"
                      />
                      <button
                        type="button"
                        onClick={() => onCustomRulesChange(customRules.filter((r) => r.id !== rule.id))}
                        className="p-1 text-slate-400 hover:text-rose-500 cursor-pointer"
                      >
                        <X className="h-3 w-3" />
                      </button>
                    </div>
                  ))}
                  <button
                    type="button"
                    onClick={addCustomRule}
                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-indigo-600 hover:underline dark:text-indigo-400 cursor-pointer"
                  >
                    <Plus className="h-3 w-3" /> Add custom rule
                  </button>
                </div>
              </div>
            </div>

            {/* Column 2: Group By (multi-level) */}
            <div className="space-y-3 p-4">
              <h3 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">
                <Layers className="h-3.5 w-3.5" /> Group By
              </h3>
              <p className="text-[11px] text-slate-500">Select multiple fields for nested grouping.</p>
              <div className="space-y-1">
                {config.groups.map((grp) => {
                  const active = chips.some((c): c is GroupChip => c.kind === 'group' && c.field === grp.field);
                  return (
                    <button
                      key={grp.id}
                      type="button"
                      onClick={() => toggleGroupBy(grp.field, grp.label)}
                      className={cn(
                        'flex w-full items-center justify-between rounded-md px-2 py-1.5 text-left text-xs transition-colors cursor-pointer',
                        active
                          ? 'bg-emerald-50 font-semibold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                          : 'text-slate-700 hover:bg-emerald-50/70 dark:text-slate-300 dark:hover:bg-emerald-950/40'
                      )}
                    >
                      <span>{grp.label}</span>
                      {active && <span className="text-[10px]">Active</span>}
                    </button>
                  );
                })}
              </div>
            </div>

            {/* Column 3: Favorites */}
            <div className="space-y-3 p-4">
              <h3 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">
                <Bookmark className="h-3.5 w-3.5" /> Favorites
              </h3>
              <div className="space-y-1.5">
                <input
                  value={favName}
                  onChange={(e) => setFavName(e.target.value)}
                  placeholder="Save current search as..."
                  className="h-8 w-full rounded-md border border-slate-200 px-2.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                />
                <div className="flex items-center justify-between text-[11px]">
                  <label className="inline-flex items-center gap-1.5 text-slate-600 dark:text-slate-300">
                    <input type="checkbox" checked={favShared} onChange={(e) => setFavShared(e.target.checked)} />
                    <Share2 className="h-3 w-3" /> Share with team
                  </label>
                  <button
                    type="button"
                    onClick={handleSaveFavorite}
                    className="rounded-md bg-amber-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-amber-600 cursor-pointer"
                  >
                    Save
                  </button>
                </div>
              </div>

              <div className="space-y-1 border-t border-slate-100 pt-2 dark:border-slate-800">
                {favorites.map((fav) => (
                  <div
                    key={fav.id}
                    className="flex items-center justify-between gap-1 rounded-md px-2 py-1.5 text-xs hover:bg-amber-50/70 dark:hover:bg-amber-950/30"
                  >
                    <button
                      type="button"
                      onClick={() => applyFavorite(fav)}
                      className="flex min-w-0 flex-1 items-center gap-1.5 text-left cursor-pointer"
                    >
                      <span className="truncate font-medium text-slate-800 dark:text-slate-100">{fav.name}</span>
                      {fav.shared && <Users className="h-3 w-3 shrink-0 text-slate-400" />}
                    </button>
                    <button
                      type="button"
                      onClick={() => toggleDefaultFavorite(fav.id)}
                      title="Set as default"
                      className={cn('p-1 cursor-pointer', fav.isDefault ? 'text-amber-500' : 'text-slate-300 hover:text-amber-500')}
                    >
                      <Star className="h-3 w-3 fill-current" />
                    </button>
                    <button
                      type="button"
                      onClick={() => deleteFavorite(fav.id)}
                      title="Delete favorite"
                      className="p-1 text-slate-300 hover:text-rose-500 cursor-pointer"
                    >
                      <Trash2 className="h-3 w-3" />
                    </button>
                  </div>
                ))}
                {favorites.length === 0 && (
                  <p className="py-2 text-[11px] text-slate-400">No saved searches yet.</p>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
