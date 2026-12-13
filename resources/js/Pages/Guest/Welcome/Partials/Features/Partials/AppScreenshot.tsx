import { useTranslation } from "react-i18next";

const ALT = {
  inventory: "CornerTill inventory page with the products, their prices, and their stock",
  checkout: "CornerTill checkout page with four products in the cart and the total",
  dashboard: "CornerTill dashboard with the sales, the bills, and the charts",
} as const;

/**
 * A screenshot of the app (demo data of ScreenshotDemoSeeder) in a simple browser
 * window frame, in the language of the page. The width and height attributes keep
 * the space of the image before it loads.
 */
export default function AppScreenshot({ page }: { page: keyof typeof ALT }) {
  const { t, i18n } = useTranslation();
  const lang = i18n.resolvedLanguage === "ar" ? "ar" : "en";
  const src = (width: number) =>
    `/assets/screenshots/home/${page}-${lang}-${width}.webp`;

  return (
    <div className="inline-block w-[280px] overflow-hidden rounded-lg border border-gray-300 bg-white text-start shadow-xl md:w-[500px]">
      <div
        className="flex h-5 items-center gap-1.5 border-b border-gray-200 bg-gray-100 px-2 md:h-7 md:gap-2 md:px-3"
        aria-hidden="true"
      >
        <span className="h-2 w-2 rounded-full bg-gray-300 md:h-2.5 md:w-2.5"></span>
        <span className="h-2 w-2 rounded-full bg-gray-300 md:h-2.5 md:w-2.5"></span>
        <span className="h-2 w-2 rounded-full bg-gray-300 md:h-2.5 md:w-2.5"></span>
      </div>
      <img
        className="block h-auto w-full"
        src={src(1000)}
        srcSet={`${src(560)} 560w, ${src(1000)} 1000w`}
        sizes="(min-width: 768px) 500px, 280px"
        width={1000}
        height={563}
        alt={t(ALT[page])}
        loading="lazy"
        decoding="async"
      />
    </div>
  );
}
