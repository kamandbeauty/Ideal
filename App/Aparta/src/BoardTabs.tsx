import './board.css';

const tabs = [
  ['general', 'اخبار عمومی'],
  ['notices', 'اخبار ساختمان'],
  ['rules', 'قوانین آپارتمان‌نشینی'],
] as const;

export type BoardTab = (typeof tabs)[number][0];

export default function BoardTabs({active, onSelect}: {active: string; onSelect: (tab: BoardTab) => void}) {
  return <nav className="board-tabs" aria-label="اخبار و قوانین">
    {tabs.map(([id, label]) => <button key={id} type="button" aria-pressed={active === id} onClick={() => onSelect(id)}>{label}</button>)}
  </nav>;
}
