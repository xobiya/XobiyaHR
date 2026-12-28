export type ChipKind = 'filter' | 'group' | 'favorite';

export type MatchMode = 'all' | 'any';

export type FilterOperator = 'contains' | 'eq' | 'neq' | 'gt' | 'lt';

export interface SearchFieldConfig {
  id: string;
  label: string;
  type: 'text' | 'number' | 'date';
}

export interface SearchFilterPreset {
  id: string;
  label: string;
  field: string;
  operator: FilterOperator;
  value: string | number;
  category?: 'general' | 'date';
}

export interface SearchGroupOption {
  id: string;
  label: string;
  field: string;
}

export interface ErpSearchConfig {
  moduleId: string;
  placeholder?: string;
  fields: SearchFieldConfig[];
  filters: SearchFilterPreset[];
  groups: SearchGroupOption[];
  numericTotalField?: string;
}

export interface FilterChip {
  kind: 'filter';
  id: string;
  field: string;
  fieldLabel: string;
  operator: FilterOperator;
  values: string[]; // OR-combined values for the same field
  label?: string;
}

export interface GroupChip {
  kind: 'group';
  id: string;
  field: string;
  label: string;
}

export interface FavoriteChip {
  kind: 'favorite';
  id: string;
  name: string;
}

export type FacetChip = FilterChip | GroupChip | FavoriteChip;

export interface CustomFilterRule {
  id: string;
  field: string;
  operator: FilterOperator;
  value: string;
}

export interface SavedFavorite {
  id: string;
  name: string;
  chips: FacetChip[];
  matchMode: MatchMode;
  isDefault: boolean;
  shared: boolean;
}

export interface NestedGroupNode<T> {
  key: string;
  label: string;
  field: string;
  depth: number;
  count: number;
  total: number;
  items: T[];
  children: NestedGroupNode<T>[];
}

function matchesCondition(raw: unknown, operator: FilterOperator, target: string): boolean {
  const valStr = String(raw ?? '').toLowerCase();
  const tgtStr = target.toLowerCase();

  if (operator === 'eq') return valStr === tgtStr;
  if (operator === 'neq') return valStr !== tgtStr;
  if (operator === 'gt') return Number(raw) > Number(target);
  if (operator === 'lt') return Number(raw) < Number(target);
  return valStr.includes(tgtStr);
}

export function applyFacetSearch<T extends Record<string, any>>(
  records: T[],
  chips: FacetChip[],
  customRules: CustomFilterRule[],
  matchMode: MatchMode
): T[] {
  const filterChips = chips.filter((c): c is FilterChip => c.kind === 'filter');
  const activeCustom = customRules.filter((r) => r.value.trim() !== '');

  return records.filter((rec) => {
    // Different filter chips combine with AND; values within the same chip combine with OR
    const chipsPass = filterChips.every((chip) => {
      if (chip.field === 'date_period') {
        const d = new Date(String(rec.date ?? ''));
        if (Number.isNaN(d.getTime())) return false;
        const now = new Date();
        return chip.values.some((period) => {
          if (period === 'month') return d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth();
          if (period === 'quarter') {
            return (
              d.getFullYear() === now.getFullYear() &&
              Math.floor(d.getMonth() / 3) === Math.floor(now.getMonth() / 3)
            );
          }
          if (period === 'year') return d.getFullYear() === now.getFullYear();
          return true;
        });
      }
      return chip.values.some((val) => matchesCondition(rec[chip.field], chip.operator, val));
    });

    if (!chipsPass) return false;
    if (activeCustom.length === 0) return true;

    const checks = activeCustom.map((rule) => matchesCondition(rec[rule.field], rule.operator, rule.value));
    return matchMode === 'all' ? checks.every(Boolean) : checks.some(Boolean);
  });
}

export function groupRecordsNested<T extends Record<string, any>>(
  records: T[],
  groupChips: GroupChip[],
  totalField?: string,
  depth = 0
): NestedGroupNode<T>[] {
  if (groupChips.length === 0 || depth >= groupChips.length) return [];

  const current = groupChips[depth];
  const map = new Map<string, T[]>();

  records.forEach((rec) => {
    const key = String(rec[current.field] ?? 'Unspecified');
    const bucket = map.get(key) ?? [];
    bucket.push(rec);
    map.set(key, bucket);
  });

  return Array.from(map.entries()).map(([label, items]) => {
    const total = totalField
      ? items.reduce((sum, item) => sum + (Number(item[totalField]) || 0), 0)
      : 0;
    return {
      key: `${depth}-${current.field}-${label}`,
      label,
      field: current.label,
      depth,
      count: items.length,
      total,
      items,
      children: groupRecordsNested(items, groupChips, totalField, depth + 1),
    };
  });
}
