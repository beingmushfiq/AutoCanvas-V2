/**
 * A real screenshot of AutoCanvas (fictional demo workspace) in a plain frame: a hairline border, a
 * soft floating shadow and a small "Sample workspace" label so nobody mistakes it for live data.
 */
export function ProductShot({
  src,
  alt,
  label,
  priority = false,
}: {
  src: string
  alt: string
  label: string
  priority?: boolean
}) {
  return (
    <figure className="relative overflow-hidden rounded-[12px] border border-border bg-surface shadow-float">
      <img
        src={src}
        alt={alt}
        width={1280}
        height={800}
        loading={priority ? 'eager' : 'lazy'}
        decoding="async"
        // On phones the screen shows larger and cropped on the right, so it stays legible.
        className="block h-auto w-[170%] max-w-none select-none sm:w-full"
      />
      <figcaption className="absolute end-2 bottom-2 rounded-full border border-border bg-surface/95 px-2 py-0.5 text-[10px] font-medium text-fg-muted sm:end-3 sm:bottom-3 sm:px-2.5 sm:py-1 sm:text-[11px]">
        {label}
      </figcaption>
    </figure>
  )
}
