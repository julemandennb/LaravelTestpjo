<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatDato } from '@/help/FormatFun';


const props = defineProps({
    conversations: {
        type: Array,
        required: true,
    },
});

const conversations = ref(props.conversations);
const selectedConversation = ref(null);
const messages = ref([]);
const messageText = ref('');
const isLoadingMessages = ref(false);
const isSending = ref(false);
const errorMessage = ref('');
const messagesContainer = ref(null);
let inboxChannelName = 'support.inbox';
let conversationChannelName = null;

function addMessage(message) {
    if (!messages.value.some((existing) => existing.id === message.id)) {
        messages.value.push(message);
    }
}

function notifyMessagesRead(count) {
    if (count) {
        window.dispatchEvent(new CustomEvent('admin-unread-messages-read', {
            detail: { type: 'livechat', count },
        }));
    }
}

async function receiveConversationMessage(message) {
    addMessage(message);

    if (
        message.sender_type === 'customer'
        && selectedConversation.value?.uuid === message.conversation_uuid
    ) {
        try {
            const response = await axios.get(`/livechat/support/${message.conversation_uuid}`);
            selectedConversation.value = response.data.conversation;
            messages.value = response.data.messages;
            notifyMessagesRead(response.data.marked_seen_count);
        } catch (error) {
            console.error('Unable to mark the support message as read:', error);
        }
    }

    await refreshConversations();
}

function subscribeToConversation(uuid) {
    if (conversationChannelName) {
        window.Echo.leave(conversationChannelName);
    }

    conversationChannelName = `support.conversation.${uuid}`;
    window.Echo.channel(conversationChannelName).listen('.SupportMessageSent', receiveConversationMessage);
}

async function refreshConversations() {
    try {
        const response = await axios.get('/livechat/support/conversations');
        conversations.value = response.data;
    } catch (error) {
        console.error('Unable to refresh support inbox:', error);
        errorMessage.value = 'The support inbox could not be refreshed.';
    }
}

async function selectConversation(conversation) {
    selectedConversation.value = conversation;
    isLoadingMessages.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.get(`/livechat/support/${conversation.uuid}`);
        selectedConversation.value = response.data.conversation;
        messages.value = response.data.messages;
        notifyMessagesRead(response.data.marked_seen_count);
        subscribeToConversation(conversation.uuid);
        await refreshConversations();
    } catch (error) {
        console.error('Unable to load support conversation:', error);
        errorMessage.value = 'The selected conversation could not be loaded.';
    } finally {
        isLoadingMessages.value = false;
    }
}

async function sendMessage() {
    const text = messageText.value.trim();

    if (!text || !selectedConversation.value || isSending.value) {
        return;
    }

    isSending.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.post(
            `/livechat/support/${selectedConversation.value.uuid}/messages`,
            { message: text },
        );
        addMessage(response.data);
        messageText.value = '';
        await refreshConversations();
    } catch (error) {
        console.error('Unable to send support reply:', error);
        errorMessage.value = 'Your reply could not be sent. Please try again.';
    } finally {
        isSending.value = false;
    }
}

function scrollToBottom() {
    nextTick(() => {
        if (messagesContainer.value) {
            messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
        }
    });
}

watch(messages, scrollToBottom, { deep: true });

onMounted(() => {
    window.Echo.private(inboxChannelName).listen('.SupportMessageSent', refreshConversations);
    if (conversations.value.length) {
        selectConversation(conversations.value[0]);
    }
});

onBeforeUnmount(() => {
    window.Echo.leave(inboxChannelName);
    if (conversationChannelName) {
        window.Echo.leave(conversationChannelName);
    }
});
</script>

<template>
    <Head title="Customer Support Inbox" />
    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Customer Support</h2>
        </template>

        <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <div class="grid min-h-[65vh] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm md:grid-cols-[20rem_1fr]">
                <aside class="border-b border-gray-200 md:border-b-0 md:border-r">
                    <h3 class="border-b border-gray-200 px-4 py-3 font-semibold">Conversations</h3>
                    <div class="max-h-[65vh] overflow-y-auto">
                        <button
                            v-for="conversation in conversations"
                            :key="conversation.uuid"
                            type="button"
                            class="block w-full border-b border-gray-100 px-4 py-3 text-left hover:bg-gray-50"
                            :class="{ 'bg-orange-50': selectedConversation?.uuid === conversation.uuid }"
                            @click="selectConversation(conversation)"
                        >
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm font-medium">Visitor {{conversation.Customer?.name ? (conversation.Customer?.name + ' ' + conversation.Customer?.uuid.slice(0, 8)) : conversation.uuid.slice(0, 8) }}</span>
                                <span
                                    v-if="conversation.unread_count"
                                    class="rounded-full bg-orange-500 px-2 py-0.5 text-xs font-semibold text-white"
                                >
                                    {{ conversation.unread_count }}
                                </span>
                            </span>
                            <span class="mt-1 block truncate text-xs text-gray-500">
                                {{ conversation.latest_message?.text || 'No messages yet' }}
                            </span>
                        </button>
                        <p v-if="!conversations.length" class="p-4 text-sm text-gray-500">
                            No support conversations yet.
                        </p>
                    </div>
                </aside>

                <section class="flex min-h-[65vh] flex-col">
                    <div v-if="selectedConversation" class="border-b border-gray-200 px-5 py-3">
                        <h3 class="font-semibold">Visitor {{selectedConversation.Customer?.name ? (selectedConversation.Customer?.name + ' ' + selectedConversation.Customer?.uuid.slice(0, 8)) : selectedConversation.uuid.slice(0, 8) }}</h3>
                        <p class="text-xs text-gray-500">{{ selectedConversation.status }}</p>
                    </div>

                    <div ref="messagesContainer" class="flex-1 space-y-3 overflow-y-auto p-5">
                        <p v-if="isLoadingMessages" class="text-sm text-gray-500">Loading messages...</p>
                        <div
                            v-for="message in messages"
                            :key="message.id"
                            class="flex"
                            :class="message.sender_type === 'support' ? 'justify-end' : 'justify-start'"
                        >
                            <p
                                class="max-w-[80%] whitespace-pre-wrap break-words rounded-2xl px-3 py-2 text-base"
                                :class="message.sender_type === 'support' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-900'"
                            >
                                {{ message.text }}
                                <span class="block text-xs" :class="message.sender_type === 'support' ? 'text-white' : 'text-gray-500'" v-if="message.created_at">
                                    {{ formatDato(message.created_at) }}
                                </span>

                                <span class="block text-xs" :class="message.sender_type === 'support' ? 'text-white' : 'text-gray-500'" v-if="message.sender_type === 'support'">
                                  {{ message.sender_name }}
                                </span>
                            </p>
                        </div>
                        <p v-if="!selectedConversation && !conversations.length" class="text-sm text-gray-500">
                            Customer messages will appear here.
                        </p>
                    </div>

                    <p v-if="errorMessage" class="px-4 pb-2 text-sm text-red-600" role="alert">
                        {{ errorMessage }}
                    </p>

                    <form
                        v-if="selectedConversation"
                        class="flex gap-2 border-t border-gray-200 p-3"
                        @submit.prevent="sendMessage"
                    >
                        <input
                            v-model="messageText"
                            type="text"
                            maxlength="5000"
                            autocomplete="off"
                            placeholder="Reply to customer..."
                            class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                        />
                        <button
                            type="submit"
                            class="rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                            :disabled="!messageText.trim() || isSending"
                        >
                            Send
                        </button>
                    </form>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
