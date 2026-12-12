import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Link } from '@inertiajs/react';
import type { ComponentType } from 'react';

type Icon = ComponentType<{ className?: string }>;

type BaseProps = {
    icon: Icon;
    label: string;
    variant?: 'default' | 'outline' | 'destructive' | 'ghost';
};

export function AdminIconLink({ icon: Icon, label, href, variant = 'outline' }: BaseProps & { href: string }) {
    return (
        <TooltipProvider delayDuration={150}>
            <Tooltip>
                <TooltipTrigger asChild>
                    <Button asChild variant={variant} size="icon" className="size-9 rounded-lg">
                        <Link href={href} aria-label={label}>
                            <Icon className="size-4" />
                        </Link>
                    </Button>
                </TooltipTrigger>
                <TooltipContent>{label}</TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}

export function AdminIconButton({
    icon: Icon,
    label,
    onClick,
    disabled = false,
    variant = 'outline',
}: BaseProps & { onClick: () => void; disabled?: boolean }) {
    return (
        <TooltipProvider delayDuration={150}>
            <Tooltip>
                <TooltipTrigger asChild>
                    <Button
                        type="button"
                        variant={variant}
                        size="icon"
                        className="size-9 rounded-lg"
                        aria-label={label}
                        disabled={disabled}
                        onClick={onClick}
                    >
                        <Icon className="size-4" />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>{label}</TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}
