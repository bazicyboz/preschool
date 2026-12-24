import { useId } from "react";

/** A smooth area line chart drawn as SVG; days without a value are skipped. Time runs left to right in both languages. */
export function AreaChart({ values, color, height, fillOpacity = 0.28, strokeWidth = 2, className }: { values: (number | null)[]; color: string; height: number; fillOpacity?: number; strokeWidth?: number; className?: string }) {
  const id = useId().replace(/:/g, "");
  const width = 300;
  const pad = 6;
  const known = values.map((v, i) => [i, v] as const).filter((p): p is readonly [number, number] => p[1] !== null);
  if (known.length < 2) return null;

  const max = Math.max(...known.map((p) => p[1]));
  const min = Math.min(...known.map((p) => p[1]));
  const span = max - min || 1;
  const pts = known.map(([i, v]) => [(i / (values.length - 1)) * width, height - pad - ((v - min) / span) * (height - pad * 2)]);
  let line = `M${pts[0][0].toFixed(1)} ${pts[0][1].toFixed(1)}`;
  for (let i = 1; i < pts.length; i++) {
    const [x0, y0] = pts[i - 1];
    const [x1, y1] = pts[i];
    const cx = (x0 + x1) / 2;
    line += ` C${cx.toFixed(1)} ${y0.toFixed(1)} ${cx.toFixed(1)} ${y1.toFixed(1)} ${x1.toFixed(1)} ${y1.toFixed(1)}`;
  }
  const area = `${line} L${pts.at(-1)![0].toFixed(1)} ${height} L${pts[0][0].toFixed(1)} ${height} Z`;

  return (
    <svg viewBox={`0 0 ${width} ${height}`} preserveAspectRatio="none" aria-hidden className={className} style={{ height, direction: "ltr" }}>
      <defs>
        <linearGradient id={id} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor={color} stopOpacity={fillOpacity} />
          <stop offset="1" stopColor={color} stopOpacity={0} />
        </linearGradient>
      </defs>
      <path d={area} fill={`url(#${id})`} />
      <path d={line} fill="none" stroke={color} strokeWidth={strokeWidth} vectorEffect="non-scaling-stroke" />
    </svg>
  );
}

/** A progress ring for a share such as staff in out of all staff. */
export function Ring({ share, size = 58 }: { share: number; size?: number }) {
  const r = size / 2 - 5;
  const c = 2 * Math.PI * r;
  return (
    <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} aria-hidden>
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="rgba(255,255,255,0.25)" strokeWidth={6} />
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="#fff" strokeWidth={6} strokeLinecap="round" strokeDasharray={`${(c * Math.min(1, Math.max(0, share))).toFixed(1)} ${c.toFixed(1)}`} transform={`rotate(-90 ${size / 2} ${size / 2})`} />
    </svg>
  );
}
