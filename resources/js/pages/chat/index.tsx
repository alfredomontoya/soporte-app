import { Head } from '@inertiajs/react';
import { ChatWidget } from '@/components/chat/chat-widget';

export default function Chat() {
    return (
        <>
            <Head title="Chat de soporte" />
            <ChatWidget />
        </>
    );
}
