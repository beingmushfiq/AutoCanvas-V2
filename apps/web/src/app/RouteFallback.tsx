import { BrandLogoAnimated } from '../components/motion/motion.tsx'

export function RouteFallback() {
  return (
    <div className="flex min-h-[45vh] w-full items-center justify-center p-12">
      <BrandLogoAnimated size={40} />
    </div>
  )
}
