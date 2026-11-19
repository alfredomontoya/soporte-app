import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    Bot,
    ChevronLeft,
    ChevronRight,
    Clock3,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { index as serviceCatalog } from '@/actions/App/Http/Controllers/ServiceCatalogController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/format-money';
import { chat } from '@/routes';
import type { HeroService } from '@/types';

const SLIDE_INTERVAL = 6500;
const FALLBACK_IMAGE = '/images/services/laptop-maintenance.svg';

type ServiceHeroCarouselProps = {
    services: HeroService[];
    currency: string;
};

export function ServiceHeroCarousel({
    services,
    currency,
}: ServiceHeroCarouselProps) {
    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const [direction, setDirection] = useState<1 | -1>(1);
    const count = services.length;

    useEffect(() => {
        if (
            count <= 1 ||
            paused ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        const timer = window.setInterval(() => {
            setDirection(1);
            setActive((current) => (current + 1) % count);
        }, SLIDE_INTERVAL);

        return () => window.clearInterval(timer);
    }, [count, paused]);

    if (count === 0) {
        return null;
    }

    const service = services[active] ?? services[0];

    if (!service) {
        return null;
    }

    const goTo = (index: number, moveDirection?: 1 | -1) => {
        const next = (index + count) % count;

        if (next === active) {
            return;
        }

        setDirection(moveDirection ?? (next > active ? 1 : -1));
        setActive(next);
    };

    return (
        <section
            aria-roledescription="carrusel"
            aria-label="Servicios destacados"
            className="relative isolate overflow-hidden rounded-3xl bg-slate-950 neon-glow"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocusCapture={() => setPaused(true)}
            onBlurCapture={() => setPaused(false)}
        >
            <div className="relative h-96 sm:h-[26rem] lg:h-[30rem]">
                {services.map((item, index) => (
                    <div
                        key={item.id}
                        aria-hidden={index !== active}
                        className={`absolute inset-0 transition-[opacity,transform] duration-1000 ease-out motion-reduce:transition-none ${
                            index === active
                                ? 'scale-105 opacity-100 motion-reduce:scale-100'
                                : 'pointer-events-none scale-100 opacity-0'
                        }`}
                    >
                        <img
                            src={item.hero_image ?? FALLBACK_IMAGE}
                            alt=""
                            className="size-full object-cover"
                            loading={index === 0 ? 'eager' : 'lazy'}
                        />
                        <div className="absolute inset-0 bg-linear-to-r from-slate-950 via-slate-950/85 to-slate-950/10" />
                        <div className="absolute inset-0 tech-grid opacity-30" />
                    </div>
                ))}

                <div className="relative z-10 flex h-full items-center px-6 sm:px-10 lg:px-14">
                    <div
                        key={active}
                        aria-live="polite"
                        className={`max-w-xl space-y-5 text-slate-50 motion-reduce:animate-none ${
                            direction === 1
                                ? 'hero-enter-next'
                                : 'hero-enter-prev'
                        }`}
                    >
                        <Badge className="w-fit border-future-cyan/30 bg-future-cyan/10 text-cyan-100 hover:bg-future-cyan/20">
                            <Sparkles className="size-3" />
                            Servicio destacado {active + 1} de {count}
                        </Badge>

                        <h2 className="text-3xl leading-tight font-semibold tracking-tight sm:text-4xl lg:text-5xl">
                            {service.name}
                        </h2>

                        <p className="max-w-lg text-sm leading-relaxed text-slate-300 sm:text-base">
                            {service.description ??
                                'Atención profesional con diagnóstico y cotización transparente.'}
                        </p>

                        <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                            <span className="text-3xl font-semibold text-cyan-300">
                                {formatMoney(
                                    service.current_price,
                                    service.currency ?? currency,
                                )}
                            </span>
                            <span className="text-xs text-slate-400 sm:text-sm">
                                Desde · el total se cotiza según modalidad
                            </span>
                        </div>

                        {service.estimated_duration_minutes !== null && (
                            <p className="flex items-center gap-2 text-xs text-slate-400">
                                <Clock3 className="size-4" />
                                Duración estimada:{' '}
                                {service.estimated_duration_minutes} minutos
                            </p>
                        )}

                        <div className="flex flex-wrap gap-3 pt-1">
                            <Button asChild>
                                <Link href={serviceCatalog()}>
                                    Ver servicios
                                    <ArrowRight />
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                className="border-white/20 bg-white/5 text-slate-50 hover:bg-white/10 hover:text-white"
                            >
                                <Link href={chat()}>
                                    <Bot />
                                    Cotizar ahora
                                </Link>
                            </Button>
                        </div>
                    </div>
                </div>

                <div className="absolute right-6 bottom-6 z-20 flex gap-2">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Servicio anterior"
                        className="size-9 rounded-full border-white/20 bg-white/10 text-slate-50 hover:bg-white/20 hover:text-white"
                        onClick={() => goTo(active - 1, -1)}
                    >
                        <ChevronLeft />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        aria-label="Servicio siguiente"
                        className="size-9 rounded-full border-white/20 bg-white/10 text-slate-50 hover:bg-white/20 hover:text-white"
                        onClick={() => goTo(active + 1, 1)}
                    >
                        <ChevronRight />
                    </Button>
                </div>

                <div className="absolute bottom-8 left-6 z-20 flex gap-2 sm:left-10 lg:left-14">
                    {services.map((item, index) => (
                        <button
                            key={item.id}
                            type="button"
                            aria-label={`Mostrar ${item.name}`}
                            aria-current={index === active}
                            onClick={() => goTo(index)}
                            className={`h-2 rounded-full transition-all duration-300 ${
                                index === active
                                    ? 'w-8 bg-cyan-300'
                                    : 'w-2 bg-white/40 hover:bg-white/70'
                            }`}
                        />
                    ))}
                </div>
            </div>
        </section>
    );
}
