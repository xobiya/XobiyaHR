import { useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { motion, AnimatePresence } from 'motion/react';
import {
  Check,
  ChevronDown,
  ArrowRight,
  ShieldCheck,
  Workflow,
  Cpu,
  Factory,
  Briefcase,
  Truck,
  Building2,
  X,
  CheckCircle2,
} from 'lucide-react';
import BrandLogo from '../BrandLogo';
import { useAuth } from '../../lib/AuthContext';
import { cn } from '../../lib/utils';

const TRUSTED_COMPANIES = [
  'Meridian Logistics',
  'Atlas Manufacturing',
  'Kestrel Health',
  'Northstar Capital',
  'Vanguard Freight',
  'Helios Robotics',
];

const CORE_PILLARS = [
  {
    title: 'Single Relational Core',
    description: 'Workers, positions, purchase orders, and invoices share one MySQL schema—zero sync lag or brittle ETL.',
    icon: Cpu,
  },
  {
    title: 'Automated Handoffs',
    description: 'One approved requisition automatically triggers hardware procurement, seat assignment, and payroll accrual.',
    icon: Workflow,
  },
  {
    title: 'Scoped Security & RBAC',
    description: 'Strict role enforcement for Admin, Manager, Accountant, Sales, and Employee terminals with audit trails.',
    icon: ShieldCheck,
  },
];

const WORKFLOW_STEPS = [
  { step: '01', label: 'Requisitions', title: 'Hiring Approved', detail: 'REQ-204 signed off by Engineering lead.' },
  { step: '02', label: 'Procurement', title: 'Hardware Ordered', detail: 'PO-4821 auto-created with 3-way match.' },
  { step: '03', label: 'Assignments', title: 'Seat Allocated', detail: 'Worker mapped to cost center & manager.' },
  { step: '04', label: 'Finance', title: 'Ledger Posted', detail: 'Payroll & asset schedule live in GL.' },
];

const INDUSTRIES = [
  {
    id: 'manufacturing',
    name: 'Manufacturing',
    icon: Factory,
    headline: 'Match certified operators to production orders',
    description: 'Unify shift attendance, safety certifications, and direct labor costing with inventory and vendor POs.',
    outcomes: ['Live work center capacity', 'Certification compliance checks', '3-way PO matching'],
  },
  {
    id: 'services',
    name: 'Services & PSA',
    icon: Briefcase,
    headline: 'Staff the right talent and protect margins',
    description: 'Balance worker skills, leave schedules, and client engagements with milestone-linked invoicing.',
    outcomes: ['Real-time utilization', 'Leave conflict alerts', 'Automated AR billing'],
  },
  {
    id: 'retail',
    name: 'Retail & Logistics',
    icon: Truck,
    headline: 'Sync multi-warehouse stock with sales velocity',
    description: 'Track vendor receipts, warehouse transfers, and B2B fulfillment inside one operational ledger.',
    outcomes: ['Multi-site stock control', 'Smart reorder triggers', 'Carrier tracking'],
  },
  {
    id: 'tech',
    name: 'Technology',
    icon: Building2,
    headline: 'Scale headcount and ARR with discipline',
    description: 'Enforce hiring budgets by department while tracking IT asset custody and consolidated reporting.',
    outcomes: ['Budgeted requisitions', 'Worker asset custody', 'Multi-entity rollups'],
  },
];

const PRICING_PLANS = [
  {
    name: 'Starter',
    description: 'Core HR and operational essentials for growing teams.',
    monthlyPrice: 12,
    annualPrice: 9,
    cta: 'Start Free Trial',
    highlighted: false,
    features: [
      'Up to 50 active workers',
      'Workers, Positions & Absences',
      'Requisitions & Assignments',
      'Role-based access control',
    ],
  },
  {
    name: 'Growth',
    description: 'Full ERP suite for multi-department organizations.',
    monthlyPrice: 24,
    annualPrice: 19,
    cta: 'Get Started',
    highlighted: true,
    features: [
      'Unlimited workers & departments',
      'HR, Finance, Sales & Procurement',
      'Cross-module workflow automation',
      'REST API & priority SLA support',
    ],
  },
  {
    name: 'Enterprise',
    description: 'Dedicated clusters, SSO, and multi-entity governance.',
    monthlyPrice: null,
    annualPrice: null,
    cta: 'Request Demo',
    highlighted: false,
    features: [
      'Multi-entity consolidation',
      'SAML SSO & SCIM provisioning',
      'Dedicated MySQL isolation',
      'Dedicated solutions architect',
    ],
  },
];

const FAQS = [
  {
    q: 'How are permissions enforced across HR and Finance?',
    a: 'Every user is scoped to a role (Admin, Manager, Accountant, Sales, or Employee). Access is enforced at both the API endpoint and UI navigation layers.',
  },
  {
    q: 'Can we start with HR and activate other modules later?',
    a: 'Yes. Launch with Workforce, Positions, and Absences in days and turn on Procurement, Sales, or Finance later with zero data migration.',
  },
  {
    q: 'Does XobiyaERP support self-hosted or dedicated deployments?',
    a: 'Yes. It runs on standard Node/Express and MySQL 8 infrastructure for either managed SaaS or isolated single-tenant hosting.',
  },
];

export function TrustedBySection() {
  return (
    <section className="py-10 border-b border-slate-200/80 dark:border-slate-800/80 bg-white dark:bg-slate-950/60">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <p className="text-center text-xs font-semibold text-slate-600 dark:text-slate-400 mb-6">
          Trusted by operations, finance, and people teams
        </p>
        <div className="flex flex-wrap items-center justify-center gap-x-8 gap-y-3">
          {TRUSTED_COMPANIES.map((company) => (
            <div
              key={company}
              className="text-sm font-bold tracking-tight text-slate-500 dark:text-slate-400 select-none"
            >
              {company}
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/**
 * Streamlined Core Architecture section replacing the redundant Capabilities,
 * Workflow Automation, Analytics, and Security blocks.
 */
export function CapabilitiesSection() {
  return (
    <section
      id="automation"
      className="py-20 lg:py-24 bg-white dark:bg-[#0B1120] border-b border-slate-200/80 dark:border-slate-800/80"
    >
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div id="security" className="max-w-2xl">
          <h2 className="text-3xl sm:text-4xl font-bold tracking-tight text-slate-900 dark:text-white">
            Enterprise rigor without legacy bloat
          </h2>
          <p className="mt-3 text-base text-slate-600 dark:text-slate-300 leading-relaxed">
            One unified schema powers your approvals, permissions, and live financials—so every department moves from the same source of truth.
          </p>
        </div>

        {/* Clean 3-Column Pillars */}
        <div className="mt-12 grid grid-cols-1 md:grid-cols-3 gap-8">
          {CORE_PILLARS.map((pillar, idx) => (
            <motion.div
              key={pillar.title}
              initial={{ opacity: 0, y: 12 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, margin: '-40px' }}
              transition={{ duration: 0.3, delay: idx * 0.06 }}
              className="flex flex-col gap-3"
            >
              <div className="w-10 h-10 rounded-xl bg-orange-50 dark:bg-orange-950/60 text-[#FE4E00] dark:text-[#FF7438] flex items-center justify-center">
                <pillar.icon size={20} />
              </div>
              <h3 className="text-lg font-bold text-slate-900 dark:text-white">{pillar.title}</h3>
              <p className="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                {pillar.description}
              </p>
            </motion.div>
          ))}
        </div>

        {/* Connected Event Flow Strip */}
        <div
          id="analytics"
          className="mt-14 pt-10 border-t border-slate-200/80 dark:border-slate-800 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4"
        >
          {WORKFLOW_STEPS.map((item) => (
            <div
              key={item.step}
              className="p-5 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800"
            >
              <div className="flex items-center justify-between mb-3">
                <span className="text-xs font-mono font-bold text-[#FE4E00] dark:text-[#FF7438]">
                  {item.step}
                </span>
                <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                  {item.label}
                </span>
              </div>
              <div className="text-sm font-bold text-slate-900 dark:text-white">{item.title}</div>
              <p className="mt-1 text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                {item.detail}
              </p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

export function IndustriesSection() {
  return (
    <section
      id="industries"
      className="py-20 lg:py-24 bg-white dark:bg-[#0B1120] border-b border-slate-200/80 dark:border-slate-800/80"
    >
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 className="font-display text-3xl sm:text-5xl font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-[1.08] mb-10">
          Made to feel{' '}
          <span className="font-semibold text-[#C23B00] dark:text-[#FF7438]">
            effortless.
          </span>
        </h2>

        {/* Asymmetric 2-Column Layout */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
          <motion.div
            initial={{ opacity: 0, y: 14 }}
            whileInView={{ opacity: 1, y: 0 }}
            viewport={{ once: true, margin: '-40px' }}
            transition={{ duration: 0.35 }}
            className="lg:col-span-7 rounded-3xl bg-[#0F172A] dark:bg-slate-900 text-white border border-slate-800 p-8 sm:p-10 flex flex-col justify-between min-h-[280px]"
          >
            <div className="w-11 h-11 rounded-full bg-white/10 text-[#FF7438] flex items-center justify-center">
              <Briefcase size={20} strokeWidth={1.8} />
            </div>
            <div className="pt-12">
              <h3 className="text-2xl sm:text-3xl font-bold tracking-tight leading-tight">
                One system, every department
              </h3>
              <p className="mt-3 text-sm sm:text-base text-slate-300 leading-relaxed max-w-lg">
                Workers, hiring requisitions, purchase orders, and sales invoices share one relational workspace—so your numbers always reconcile across teams.
              </p>
            </div>
          </motion.div>

          <div className="lg:col-span-5 flex flex-col gap-6">
            <motion.div
              initial={{ opacity: 0, y: 14 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, margin: '-40px' }}
              transition={{ duration: 0.35, delay: 0.06 }}
              className="flex-1 rounded-3xl bg-[#F4F5F7] dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800 p-7 flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-full bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800 text-[#C23B00] dark:text-[#FF7438] flex items-center justify-center">
                <Factory size={18} strokeWidth={1.8} />
              </div>
              <div className="pt-6">
                <h3 className="text-xl font-bold tracking-tight text-slate-900 dark:text-white">
                  Simple from day one
                </h3>
                <p className="mt-2 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                  Clean, consistent screens for HR, procurement, and sales teams without weeks of training.
                </p>
              </div>
            </motion.div>

            <motion.div
              initial={{ opacity: 0, y: 14 }}
              whileInView={{ opacity: 1, y: 0 }}
              viewport={{ once: true, margin: '-40px' }}
              transition={{ duration: 0.35, delay: 0.12 }}
              className="flex-1 rounded-3xl bg-[#F4F5F7] dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800 p-7 flex flex-col justify-between"
            >
              <div className="w-10 h-10 rounded-full bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800 text-[#C23B00] dark:text-[#FF7438] flex items-center justify-center">
                <Building2 size={18} strokeWidth={1.8} />
              </div>
              <div className="pt-6">
                <h3 className="text-xl font-bold tracking-tight text-slate-900 dark:text-white">
                  Role-scoped by design
                </h3>
                <p className="mt-2 text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                  Built for manufacturing, services, retail, and tech teams with strict tenant isolation.
                </p>
              </div>
            </motion.div>
          </div>
        </div>
      </div>
    </section>
  );
}

export function PricingSection({ onOpenDemo }: { onOpenDemo: () => void }) {
  const [annual, setAnnual] = useState(true);
  const navigate = useNavigate();

  return (
    <section
      id="pricing"
      className="py-20 lg:py-24 bg-white dark:bg-[#0B1120] border-b border-slate-200/80 dark:border-slate-800/80"
    >
      <div className="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-6 mb-12">
          <div className="max-w-xl">
            <h2 className="font-display text-3xl sm:text-5xl font-extrabold tracking-[-0.03em] text-slate-900 dark:text-white leading-[1.08]">
              Pricing that scales{' '}
              <span className="font-semibold text-[#C23B00] dark:text-[#FF7438]">
                with you.
              </span>
            </h2>
            <p className="mt-3 text-slate-600 dark:text-slate-300">
              Start with core HR or unlock the full ERP suite. No hidden setup fees.
            </p>
          </div>

          {/* Pill Toggle */}
          <div className="inline-flex items-center gap-1 p-1 rounded-full bg-[#F4F5F7] dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 self-start">
            <button
              type="button"
              onClick={() => setAnnual(false)}
              className={cn(
                'px-4 py-2 min-h-[40px] rounded-full text-xs font-semibold transition-all cursor-pointer',
                !annual
                  ? 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-xs'
                  : 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
              )}
            >
              Monthly
            </button>
            <button
              type="button"
              onClick={() => setAnnual(true)}
              className={cn(
                'px-4 py-2 min-h-[40px] rounded-full text-xs font-semibold transition-all cursor-pointer inline-flex items-center gap-1.5',
                annual
                  ? 'bg-white dark:bg-slate-800 text-slate-900 dark:text-white shadow-xs'
                  : 'text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'
              )}
            >
              Annual
              <span className="px-1.5 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 text-[10px] font-bold">
                -20%
              </span>
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-stretch">
          {PRICING_PLANS.map((plan) => {
            const price = annual ? plan.annualPrice : plan.monthlyPrice;
            const featured = plan.highlighted;

            return (
              <div
                key={plan.name}
                className={cn(
                  'rounded-3xl p-8 sm:p-9 flex flex-col justify-between transition-all border',
                  featured
                    ? 'bg-[#0F172A] dark:bg-slate-950 text-white border-[#0F172A] dark:border-[#FE4E00]/50 shadow-[0_24px_48px_rgba(15,23,42,0.18)] lg:-my-2'
                    : 'bg-[#F4F5F7] dark:bg-slate-900 text-slate-900 dark:text-white border-slate-200/70 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'
                )}
              >
                <div>
                  <div className="flex items-center justify-between gap-3 mb-5">
                    <h3 className={cn('text-2xl font-bold tracking-tight', featured ? 'text-white' : 'text-slate-900 dark:text-white')}>
                      {plan.name}
                    </h3>
                    {featured && (
                      <span className="px-3 py-1 rounded-full text-xs font-bold bg-[#FE4E00] text-[#0F172A]">
                        Popular
                      </span>
                    )}
                  </div>
                  <p className={cn('mt-2 text-sm leading-relaxed', featured ? 'text-slate-300' : 'text-slate-600 dark:text-slate-400')}>
                    {plan.description}
                  </p>

                  {/* Price */}
                  <div className={cn('mt-7 pb-7 border-b flex items-baseline gap-1.5', featured ? 'border-white/10' : 'border-slate-300/60 dark:border-slate-800')}>
                    {price !== null ? (
                      <>
                        <span className={cn('text-5xl font-bold font-mono tracking-tight tabular-nums', featured ? 'text-white' : 'text-slate-900 dark:text-white')}>
                          ${price}
                        </span>
                        <span className={cn('text-xs', featured ? 'text-slate-400' : 'text-slate-500 dark:text-slate-400')}>
                          / user / month
                        </span>
                      </>
                    ) : (
                      <span className={cn('text-4xl font-bold tracking-tight', featured ? 'text-white' : 'text-slate-900 dark:text-white')}>
                        Custom
                      </span>
                    )}
                  </div>

                  {/* Feature List */}
                  <ul className="mt-7 space-y-3">
                    {plan.features.map((feat) => (
                      <li
                        key={feat}
                        className={cn(
                          'flex items-start gap-2.5 text-sm',
                          featured ? 'text-slate-200' : 'text-slate-700 dark:text-slate-300'
                        )}
                      >
                        <span
                          className={cn(
                            'w-5 h-5 rounded-full flex items-center justify-center shrink-0 mt-0.5',
                            featured
                              ? 'bg-[#FE4E00]/20 text-[#FF7438]'
                              : 'bg-white dark:bg-slate-950 text-[#FE4E00] border border-slate-200/80 dark:border-slate-800'
                          )}
                        >
                          <Check size={12} strokeWidth={2.5} />
                        </span>
                        <span>{feat}</span>
                      </li>
                    ))}
                  </ul>
                </div>

                {/* Pill CTA */}
                <button
                  type="button"
                  onClick={() => (price === null ? onOpenDemo() : navigate('/login'))}
                  className={cn(
                    'mt-9 w-full py-3 min-h-[44px] rounded-full text-sm font-bold transition-all cursor-pointer inline-flex items-center justify-center gap-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00]',
                    featured
                      ? 'bg-[#FE4E00] hover:bg-[#E54600] text-[#0F172A] shadow-sm'
                      : 'bg-white dark:bg-slate-950 text-slate-900 dark:text-white border border-slate-300/80 dark:border-slate-700 hover:border-[#FE4E00] hover:text-[#C23B00]'
                  )}
                >
                  <span>{plan.cta}</span>
                  <ArrowRight size={15} />
                </button>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}

export function FaqSection() {
  const [openIndex, setOpenIndex] = useState<number | null>(0);

  return (
    <section id="faq" className="py-20 bg-slate-50/70 dark:bg-slate-900/30">
      <div className="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
        <h2 className="font-display text-3xl font-extrabold tracking-[-0.025em] text-slate-900 dark:text-white text-center mb-10">
          Frequently asked questions
        </h2>
        <div className="divide-y divide-slate-200 dark:divide-slate-800 border-y border-slate-200 dark:border-slate-800">
          {FAQS.map((item, idx) => {
            const isOpen = openIndex === idx;
            return (
              <div key={item.q}>
                <button
                  type="button"
                  aria-expanded={isOpen}
                  aria-controls={`faq-panel-${idx}`}
                  onClick={() => setOpenIndex(isOpen ? null : idx)}
                  className="w-full py-5 text-left flex items-center justify-between gap-4 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] rounded-sm"
                >
                  <span className="text-sm sm:text-base font-semibold text-slate-900 dark:text-white">
                    {item.q}
                  </span>
                  <ChevronDown
                    size={16}
                    className={cn('text-slate-400 shrink-0 transition-transform duration-200', isOpen && 'rotate-180')}
                  />
                </button>
                <AnimatePresence initial={false}>
                  {isOpen && (
                    <motion.div
                      id={`faq-panel-${idx}`}
                      initial={{ height: 0, opacity: 0 }}
                      animate={{ height: 'auto', opacity: 1 }}
                      exit={{ height: 0, opacity: 0 }}
                      transition={{ duration: 0.2 }}
                      className="overflow-hidden"
                    >
                      <p className="pb-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                        {item.a}
                      </p>
                    </motion.div>
                  )}
                </AnimatePresence>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}

export function FinalCtaSection({ onOpenDemo }: { onOpenDemo: () => void }) {
  const navigate = useNavigate();
  const { user } = useAuth();

  return (
    <section className="bg-white dark:bg-[#0B1120] py-16 sm:py-20 lg:py-24 px-4 sm:px-6 lg:px-8">
      <div className="relative overflow-hidden max-w-6xl mx-auto rounded-3xl bg-[#0B0B0D] text-white border border-slate-800 shadow-[0_28px_60px_rgba(15,23,42,0.18)]">
        <div className="relative max-w-3xl mx-auto px-6 sm:px-10 py-16 sm:py-20 text-center">
          <h2 className="font-display text-3xl sm:text-5xl font-extrabold tracking-[-0.03em] text-white leading-[1.08]">
            Run xobiyaERP on{' '}
            <span className="font-semibold text-[#FF7438]">one core</span>.
          </h2>

          <p className="mt-5 text-sm sm:text-base text-neutral-300 max-w-lg mx-auto leading-relaxed">
            Unify HR, finance, procurement, inventory, and sales inside a single workspace built for growing organizations.
          </p>

          {/* Pill CTA with circular arrow badge */}
          <div className="mt-8 flex justify-center">
            <button
              type="button"
              onClick={() => navigate(user ? '/dashboard' : '/login')}
              className="group inline-flex items-center gap-3 pl-6 pr-2 py-2 min-h-[44px] rounded-full bg-[#FE4E00] hover:bg-[#E54600] text-[#0F172A] text-sm font-bold transition-all shadow-lg cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0B0B0D]"
            >
              <span>{user ? 'Open Dashboard' : 'Get started free'}</span>
              <span className="w-8 h-8 rounded-full bg-[#0F172A] text-white flex items-center justify-center transition-transform group-hover:translate-x-0.5">
                <ArrowRight size={15} />
              </span>
            </button>
          </div>

          <p className="mt-5 text-xs text-neutral-300">
            No lock-in · Flexible monthly or annual plans ·{' '}
            <button
              type="button"
              onClick={onOpenDemo}
              className="text-white underline underline-offset-4 hover:text-[#FF7438] transition-colors cursor-pointer py-1 px-1"
            >
              Request a demo
            </button>
          </p>
        </div>
      </div>
    </section>
  );
}

export function FooterSection() {
  const navigate = useNavigate();
  const [email, setEmail] = useState('');
  const [subscribed, setSubscribed] = useState(false);

  const scrollTo = (id: string) => {
    document.querySelector(id)?.scrollIntoView({ behavior: 'smooth' });
  };

  const handleSubscribe = (e: FormEvent) => {
    e.preventDefault();
    if (!email.trim()) return;
    setSubscribed(true);
    setEmail('');
  };

  const linkClass =
    'inline-flex items-center min-h-[36px] text-sm text-neutral-300 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] rounded-sm transition-colors cursor-pointer';

  return (
    <footer className="bg-[#050507] text-white border-t border-white/10">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-16 pb-10">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 pb-14 border-b border-white/10">
          {/* Brand + Updates */}
          <div className="lg:col-span-4 space-y-5">
            <div className="flex items-center gap-2.5">
              <BrandLogo />
              <span className="font-bold tracking-tight text-lg text-white">xobiyaERP</span>
            </div>

            <p className="text-sm text-neutral-300 max-w-sm leading-relaxed">
              Manage people, finance, procurement, and sales from one unified workspace.
            </p>

            <div className="pt-1 max-w-sm">
              <p className="text-xs font-semibold text-neutral-200 mb-2.5">
                Get product &amp; release updates
              </p>
              {subscribed ? (
                <p
                  role="status"
                  className="inline-flex items-center gap-2 text-xs font-medium text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-3 py-2 rounded-lg"
                >
                  <CheckCircle2 size={14} />
                  Subscribed—we will keep you posted.
                </p>
              ) : (
                <form onSubmit={handleSubscribe} className="flex flex-col sm:flex-row gap-2">
                  <label htmlFor="footer-email" className="sr-only">
                    Work email address
                  </label>
                  <input
                    id="footer-email"
                    type="email"
                    required
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="you@company.com"
                    className="flex-1 min-w-0 min-h-[44px] px-3 py-2 rounded-lg bg-white/5 border border-white/15 text-sm text-white placeholder:text-neutral-400 focus:outline-none focus:border-[#FE4E00] focus:ring-2 focus:ring-[#FE4E00]/30"
                  />
                  <button
                    type="submit"
                    className="px-4 py-2 min-h-[44px] rounded-lg bg-[#FE4E00] hover:bg-[#E54600] text-[#0F172A] text-sm font-bold transition-colors cursor-pointer shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#FE4E00] focus-visible:ring-offset-2 focus-visible:ring-offset-[#050507]"
                  >
                    Subscribe
                  </button>
                </form>
              )}
            </div>

            <div className="pt-1">
              <span className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/5 border border-white/10 text-xs text-neutral-300">
                <span className="w-2 h-2 rounded-full bg-emerald-400" />
                All systems operational
              </span>
            </div>
          </div>

          {/* 4-Column Sitemap */}
          <div className="lg:col-span-8 grid grid-cols-2 sm:grid-cols-4 gap-8">
            <div>
              <h3 className="text-xs font-bold text-white mb-4">Platform</h3>
              <ul className="space-y-1.5">
                <li><button type="button" onClick={() => navigate('/products')} className={linkClass}>All Modules</button></li>
                <li><button type="button" onClick={() => navigate('/solutions')} className={linkClass}>Solutions</button></li>
                <li><button type="button" onClick={() => navigate('/pricing')} className={linkClass}>Pricing</button></li>
                <li><button type="button" onClick={() => navigate('/resources')} className={linkClass}>Resources</button></li>
              </ul>
            </div>

            <div>
              <h3 className="text-xs font-bold text-white mb-4">Industries</h3>
              <ul className="space-y-1.5">
                <li><button type="button" onClick={() => navigate('/industries')} className={linkClass}>Manufacturing</button></li>
                <li><button type="button" onClick={() => navigate('/industries')} className={linkClass}>Services &amp; PSA</button></li>
                <li><button type="button" onClick={() => navigate('/industries')} className={linkClass}>Retail &amp; Logistics</button></li>
                <li><button type="button" onClick={() => navigate('/industries')} className={linkClass}>Technology</button></li>
              </ul>
            </div>

            <div>
              <h3 className="text-xs font-bold text-white mb-4">Company</h3>
              <ul className="space-y-1.5">
                <li><button type="button" onClick={() => navigate('/about')} className={linkClass}>About</button></li>
                <li><button type="button" onClick={() => navigate('/contact')} className={linkClass}>Contact</button></li>
                <li><button type="button" onClick={() => navigate('/resources')} className={linkClass}>FAQ &amp; Guides</button></li>
              </ul>
            </div>

            <div>
              <h3 className="text-xs font-bold text-white mb-4">Workspace</h3>
              <ul className="space-y-1.5">
                <li><button type="button" onClick={() => navigate('/login')} className={linkClass}>Sign In</button></li>
                <li><button type="button" onClick={() => navigate('/dashboard')} className={linkClass}>Dashboard</button></li>
                <li><button type="button" onClick={() => navigate('/ecosystem')} className={linkClass}>ERP Ecosystem</button></li>
              </ul>
            </div>
          </div>
        </div>

        <div className="pt-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-neutral-300">
          <div className="flex flex-wrap items-center justify-center sm:justify-start gap-x-5 gap-y-2">
            <span>© {new Date().getFullYear()} xobiyaERP. All rights reserved.</span>
            <button type="button" onClick={() => scrollTo('#security')} className="hover:text-white transition-colors cursor-pointer py-1">Security</button>
            <button type="button" onClick={() => scrollTo('#faq')} className="hover:text-white transition-colors cursor-pointer py-1">Privacy</button>
            <button type="button" onClick={() => scrollTo('#faq')} className="hover:text-white transition-colors cursor-pointer py-1">Terms</button>
          </div>
          <span className="text-neutral-400">v1.0 · Operational Core</span>
        </div>
      </div>
    </footer>
  );
}

export function DemoRequestModal({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [submitted, setSubmitted] = useState(false);
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [company, setCompany] = useState('');

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    setSubmitted(true);
  };

  const resetAndClose = () => {
    setSubmitted(false);
    setName('');
    setEmail('');
    setCompany('');
    onClose();
  };

  return (
    <AnimatePresence>
      {open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
          <motion.div
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            onClick={resetAndClose}
            className="fixed inset-0 bg-slate-950/60 backdrop-blur-sm"
          />
          <motion.div
            role="dialog"
            aria-modal="true"
            aria-labelledby="demo-modal-title"
            initial={{ opacity: 0, scale: 0.96, y: 8 }}
            animate={{ opacity: 1, scale: 1, y: 0 }}
            exit={{ opacity: 0, scale: 0.96, y: 8 }}
            className="relative z-10 w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 shadow-2xl"
          >
            <div className="flex items-center justify-between mb-4">
              <h3 id="demo-modal-title" className="text-lg font-bold text-slate-900 dark:text-white">
                Request Enterprise Demo
              </h3>
              <button
                type="button"
                aria-label="Close modal"
                onClick={resetAndClose}
                className="p-1.5 rounded-md text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
              >
                <X size={18} />
              </button>
            </div>

            {submitted ? (
              <div className="py-6 text-center space-y-3">
                <div className="w-12 h-12 rounded-full bg-emerald-50 dark:bg-emerald-950 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mx-auto">
                  <CheckCircle2 size={24} />
                </div>
                <p className="text-base font-bold text-slate-900 dark:text-white">Demo request received</p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                  We have logged your request for <span className="font-semibold">{company || 'your team'}</span> and will reach out to <span className="font-semibold">{email}</span>.
                </p>
                <button type="button" onClick={resetAndClose} className="btn-primary mt-4 w-full">
                  Done
                </button>
              </div>
            ) : (
              <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                  <label htmlFor="demo-name" className="label-swiss">Full Name</label>
                  <input
                    id="demo-name"
                    type="text"
                    required
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder="Alex Morgan"
                    className="input-swiss"
                  />
                </div>
                <div>
                  <label htmlFor="demo-email" className="label-swiss">Work Email</label>
                  <input
                    id="demo-email"
                    type="email"
                    required
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="alex@company.com"
                    className="input-swiss"
                  />
                </div>
                <div>
                  <label htmlFor="demo-company" className="label-swiss">Company</label>
                  <input
                    id="demo-company"
                    type="text"
                    required
                    value={company}
                    onChange={(e) => setCompany(e.target.value)}
                    placeholder="Meridian Logistics"
                    className="input-swiss"
                  />
                </div>
                <button type="submit" className="btn-primary w-full py-2.5">
                  Schedule Walkthrough
                </button>
              </form>
            )}
          </motion.div>
        </div>
      )}
    </AnimatePresence>
  );
}
