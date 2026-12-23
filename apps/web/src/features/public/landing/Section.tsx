/** The heading and lead that open each landing section: no eyebrow, no animation. */
export function SectionHeading({
  id,
  title,
  lead,
  center = false,
}: {
  id: string
  title: string
  lead?: string
  center?: boolean
}) {
  return (
    <div className={center ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl'}>
      <h2
        id={id}
        className="section-title text-[clamp(1.9rem,3.6vw,2.75rem)] leading-[1.1] font-semibold tracking-[-0.03em] text-balance text-fg"
      >
        {title}
      </h2>
      {lead ? (
        <p className="mt-4 text-[clamp(1rem,1.2vw,1.1rem)] leading-relaxed text-pretty text-fg-muted">
          {lead}
        </p>
      ) : null}
    </div>
  )
}
