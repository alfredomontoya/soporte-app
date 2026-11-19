import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Bot,
    Clock3,
    Cpu,
    Headset,
    ShieldCheck,
    Sparkles,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { index as serviceCatalog } from '@/actions/App/Http/Controllers/ServiceCatalogController';
import { ServiceHeroCarousel } from '@/components/service-hero-carousel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { chat, dashboard, login, register } from '@/routes';
import type { WelcomeProps } from '@/types';

const features: Array<{
    icon: LucideIcon;
    title: string;
    body: string;
}> = [
    {
        icon: Cpu,
        title: 'Diagnóstico inteligente',
        body: 'El asistente guía la selección del servicio y prepara la cotización con reglas del negocio.',
    },
    {
        icon: Clock3,
        title: 'Respuesta inmediata',
        body: 'Explora precios de referencia y solicita atención sin esperar a un correo.',
    },
    {
        icon: ShieldCheck,
        title: 'Precios transparentes',
        body: 'El importe final se calcula en el servidor según modalidad, domicilio y promociones vigentes.',
    },
];

export default function Welcome({ top_services, currency }: WelcomeProps) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Soporte técnico" />
            <div className="relative min-h-svh overflow-hidden bg-background text-foreground">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 tech-grid opacity-30"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-48 left-1/2 size-[38rem] -translate-x-1/2 rounded-full bg-future-cyan/10 blur-3xl"
                />
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute top-1/3 -right-40 size-[32rem] rounded-full bg-future-violet/10 blur-3xl"
                />

                <header className="relative z-20 border-b border-border/60 glass-panel">
                    <div className="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-3">
                        <Link
                            href="/"
                            className="flex items-center gap-2 font-semibold tracking-tight"
                        >
                            <span className="flex size-9 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-lg shadow-primary/25">
                                <Wrench className="size-4" />
                            </span>
                            Soporte Técnico
                        </Link>

                        <nav className="flex flex-wrap items-center gap-1 sm:gap-2">
                            <Button asChild variant="ghost" size="sm">
                                <Link href={serviceCatalog()}>
                                    Servicios y precios
                                </Link>
                            </Button>
                            <Button asChild variant="ghost" size="sm">
                                <Link href={chat()}>Solicitar soporte</Link>
                            </Button>
                            {auth.user ? (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={dashboard()}>Panel</Link>
                                </Button>
                            ) : (
                                <>
                                    <Button asChild variant="ghost" size="sm">
                                        <Link href={login()}>Ingresar</Link>
                                    </Button>
                                    <Button asChild size="sm">
                                        <Link href={register()}>
                                            Registrarse
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                <main className="relative z-10 mx-auto w-full max-w-6xl space-y-12 px-4 py-12 pb-20">
                    <section className="max-w-3xl space-y-5">
                        <Badge className="w-fit border-future-cyan/30 bg-future-cyan/10 text-cyan-700 dark:text-cyan-200">
                            <Sparkles className="size-3" />
                            Soporte técnico de nueva generación
                        </Badge>
                        <h1 className="text-4xl leading-[1.1] font-semibold tracking-tight sm:text-5xl lg:text-6xl">
                            Tu tecnología,{' '}
                            <span className="bg-linear-to-r from-cyan-600 to-violet-600 bg-clip-text text-transparent dark:from-cyan-300 dark:to-violet-300">
                                en buenas manos.
                            </span>
                        </h1>
                        <p className="max-w-2xl text-base leading-relaxed text-muted-foreground sm:text-lg">
                            Descubre servicios, compara precios base y abre una
                            conversación con nuestro asistente para recibir una
                            cotización clara en minutos.
                        </p>
                        <div className="flex flex-wrap gap-3 pt-2">
                            <Button asChild size="lg">
                                <Link href={serviceCatalog()}>
                                    Explorar servicios
                                    <ArrowRight />
                                </Link>
                            </Button>
                            <Button asChild size="lg" variant="outline">
                                <Link href={chat()}>
                                    <Bot />
                                    Abrir asistente
                                </Link>
                            </Button>
                        </div>
                    </section>

                    <ServiceHeroCarousel
                        services={top_services}
                        currency={currency}
                    />

                    <section className="grid gap-4 md:grid-cols-3">
                        {features.map((feature) => (
                            <Card
                                key={feature.title}
                                className="gap-3 pt-6 glass-panel"
                            >
                                <CardHeader className="gap-3">
                                    <span className="flex size-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <feature.icon className="size-5" />
                                    </span>
                                    <CardTitle className="text-base">
                                        {feature.title}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <CardDescription>
                                        {feature.body}
                                    </CardDescription>
                                </CardContent>
                            </Card>
                        ))}
                    </section>

                    <section className="rounded-3xl p-6 neon-glow glass-panel sm:p-10">
                        <div className="grid gap-6 md:grid-cols-[1fr_auto] md:items-center">
                            <div className="space-y-3">
                                <Badge variant="secondary" className="w-fit">
                                    <Headset className="size-3" />
                                    Atención continua
                                </Badge>
                                <h2 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                                    ¿No sabes qué servicio elegir?
                                </h2>
                                <p className="max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base">
                                    Cuéntale al asistente qué ocurre y él te
                                    guiará paso a paso hasta la solicitud. Si
                                    necesitas a una persona, puedes pedir un
                                    asesor desde la misma conversación.
                                </p>
                            </div>
                            <Button asChild size="lg">
                                <Link href={chat()}>
                                    Hablar con el asistente
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </div>
                    </section>
                </main>
            </div>
        </>
    );
}
