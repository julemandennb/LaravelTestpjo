<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import ChatIcon from '@/Svg/ChatIcon.vue';
import { formatDato } from '@/help/FormatFun';


const isOpen = ref(false);
const isLoading = ref(false);
const isSending = ref(false);
const conversationUuid = ref(null);
const messages = ref([]);
const messageText = ref('');
const errorMessage = ref('');
const unreadCount = ref(0);
const messagesContainer = ref(null);
let channelName = null;
let sessionPromise = null;
const storageKey = 'supportConversationUuid';

function storedConversationUuid() {
    try {
        return window.localStorage.getItem(storageKey) || '';
    } catch (error) {
        console.error('Unable to read the saved support conversation:', error);
        return '';
    }
}

function requestHeaders() {
    return {
        'X-Support-Conversation': conversationUuid.value || storedConversationUuid(),
    };
}

function rememberConversation(uuid) {
    conversationUuid.value = uuid;

    try {
        if (uuid) {
            window.localStorage.setItem(storageKey, uuid);
        } else {
            window.localStorage.removeItem(storageKey);
        }
    } catch (error) {
        console.error('Unable to save the support conversation:', error);
    }
}

function addMessage(message) {
    if (!messages.value.some((existing) => existing.id === message.id)) {
        messages.value.push(message);
    }
}

function subscribeToConversation(uuid) {
    if (channelName) {
        window.Echo.leave(channelName);
    }

    channelName = `support.conversation.${uuid}`;
    window.Echo.channel(channelName).listen('.SupportMessageSent', (message) => {
        addMessage(message);

        if (message.sender_type === 'support') {
            if (isOpen.value) {
                markMessagesSeen();
            } else {
                unreadCount.value++;
            }
        }
    });
}

async function loadSession() {
    try {
        const response = await axios.get('/support-chat/session', {
            headers: requestHeaders(),
        });
        rememberConversation(response.data.conversation_uuid);
        messages.value = response.data.messages;
        unreadCount.value = messages.value.filter(
            (message) => message.sender_type === 'support' && !message.seen,
        ).length;

        if (conversationUuid.value) {
            subscribeToConversation(conversationUuid.value);
        }
    } catch (error) {
        console.error('Unable to load support chat:', error);
        errorMessage.value = 'Support chat could not be loaded. Please try again.';
    }
}

async function markMessagesSeen() {
    if (!conversationUuid.value) {
        return;
    }

    try {
        await axios.patch('/support-chat/seen', {}, {
            headers: requestHeaders(),
        });
        messages.value.forEach((message) => {
            if (message.sender_type === 'support') {
                message.seen = true;
            }
        });
        unreadCount.value = 0;
    } catch (error) {
        console.error('Unable to mark support messages as seen:', error);
        errorMessage.value = 'Messages could not be marked as read.';
    }
}

async function openChat() {
    isOpen.value = true;
    errorMessage.value = '';
    await sessionPromise;

    if (!conversationUuid.value) {
        isLoading.value = true;

        try {
            const response = await axios.post('/support-chat/session', {}, {
                headers: requestHeaders(),
            });
            rememberConversation(response.data.conversation_uuid);
            subscribeToConversation(conversationUuid.value);
        } catch (error) {
            console.error('Unable to start support chat:', error);
            errorMessage.value = 'Support chat could not be started. Please try again.';
        } finally {
            isLoading.value = false;
        }
    }

    await markMessagesSeen();
}

async function sendMessage() {
    const text = messageText.value.trim();

    if (!text || isSending.value || !conversationUuid.value) {
        return;
    }

    isSending.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.post(
            '/support-chat/messages',
            { message: text },
            { headers: requestHeaders() },
        );
        addMessage(response.data);
        messageText.value = '';
    } catch (error) {
        console.error('Unable to send support message:', error);
        errorMessage.value = 'Your message could not be sent. Please try again.';
    } finally {
        isSending.value = false;
    }
}

async function scrollToBottom() {
    await nextTick();
    if (messagesContainer.value) {
        messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
    }
}

watch(messages, scrollToBottom, { deep: true });

onMounted(() => {
    sessionPromise = loadSession();
});

onBeforeUnmount(() => {
    if (channelName) {
        window.Echo.leave(channelName);
    }
});
</script>

<template>
    <div class="fixed bottom-5 right-5 z-[90]">
        <section
            v-if="isOpen"
            class="mb-3 flex h-[min(34rem,calc(100dvh-7rem))] w-[calc(100vw-2.5rem)] flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl sm:w-96"
            aria-label="Support chat"
        >
            <header class="flex items-center justify-between bg-gray-900 px-4 py-3 text-white">
                <div>
                    <h2 class="font-semibold">Support Chat</h2>
                    <p class="text-xs text-gray-300">How can we help?</p>
                </div>
                <button
                    type="button"
                    class="rounded p-2 text-gray-200 hover:bg-gray-700 hover:text-white"
                    aria-label="Minimize support chat"
                    @click="isOpen = false"
                >
                    <span aria-hidden="true">−</span>
                </button>
            </header>

            <div ref="messagesContainer" class="flex-1 space-y-3 overflow-y-auto p-4">
                <p v-if="!messages.length && !isLoading" class="text-sm text-gray-500">
                    Hello! Send us a message and our support team will get back to you.
                </p>
                <div
                    v-for="message in messages"
                    :key="message.id"
                    class="flex"
                    :class="message.sender_type === 'customer' ? 'justify-end' : 'justify-start'"
                >
                    <p
                        class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl px-3 py-2 text-sm"
                        :class="message.sender_type === 'customer' ? 'bg-orange-500 text-white' : 'bg-gray-100 text-gray-900'"
                    >
                        {{ message.text }}
                        <span class="block text-xs" :class="message.sender_type === 'support' ? 'text-gray-500':'text-white'  " v-if="message.created_at">
                            {{ formatDato(message.created_at) }}
                        </span>
                    </p>
                </div>
                <p v-if="isLoading" class="text-sm text-gray-500">Starting chat...</p>
            </div>

            <p v-if="errorMessage" class="px-4 pb-2 text-sm text-red-600" role="alert">
                {{ errorMessage }}
            </p>

            <form class="flex gap-2 border-t border-gray-200 p-3" @submit.prevent="sendMessage">
                <input
                    v-model="messageText"
                    type="text"
                    maxlength="5000"
                    autocomplete="off"
                    placeholder="Type a message..."
                    aria-label="Your message"
                    class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm focus:border-orange-500 focus:ring-orange-500"
                    :disabled="!conversationUuid || isLoading"
                />
                <button
                    type="submit"
                    class="rounded-lg bg-orange-500 px-4 text-sm font-semibold text-white hover:bg-orange-600 disabled:opacity-50"
                    :disabled="!messageText.trim() || isSending || !conversationUuid"
                >
                    Send
                </button>
            </form>
        </section>

        <button
            type="button"
            class="relative ml-auto flex h-14 w-14 items-center justify-center rounded-full bg-orange-500 text-2xl text-white shadow-lg transition hover:bg-orange-600 focus:outline-none focus:ring-4 focus:ring-orange-200"
            :aria-label="isOpen ? 'Minimize support chat' : 'Open support chat'"
            :aria-expanded="isOpen"
            @click="isOpen ? (isOpen = false) : openChat()"
        >
            <ChatIcon />
            <span
                v-if="unreadCount && !isOpen"
                class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-xs font-bold text-white"
                aria-label="Unread messages"
            >
                {{ unreadCount > 9 ? '9+' : unreadCount }}
            </span>
        </button>
    </div>
</template>
