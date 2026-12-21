import { InfoIcon } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import type { TeamInvitationContext } from '@/types';

type Props = {
    invitation: TeamInvitationContext;
    action: 'Log in' | 'Register';
};

export default function TeamInvitationAlert({ invitation, action }: Props) {
    return (
        <Alert
            data-test="team-invitation-alert"
            className="border-border bg-secondary text-secondary-foreground [&>svg]:text-primary"
        >
            <InfoIcon />
            <AlertDescription className="text-secondary-foreground">
                {action === 'Log in' ? 'Iniciá sesión' : 'Registrate'} para
                sumarte al equipo “{invitation.teamName}”.
            </AlertDescription>
        </Alert>
    );
}
