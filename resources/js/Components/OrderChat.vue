<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import { formatDato } from '@/help/FormatFun.js';

const props = defineProps({
    orderUuid: {
        type: String,
        required: true,
    },
    isStaff: {
        type: Boolean,
        default: false,
    },
});

const messages = ref([]);
const messageText = ref('');
const messagesContainer = ref(null);
const isLoading = ref(true);
const isSending = ref(false);
const errorMessage = ref('');
const isOtherTyping = ref(false);
const channelName = `order.chat.${props.orderUuid}`;
let typingHeartbeat = null;
let typingExpiry = null;

function addMessage(message) {
    if (!messages.value.some((existing) => existing.id === message.id)) {
        messages.value.push(message);
        scrollToBottom();
    }

    clearTimeout(typingExpiry);
    isOtherTyping.value = false;
}

function isOwnMessage(message) {
    return props.isStaff
        ? message.sender_type === 'support'
        : message.sender_type === 'customer';
}

async function scrollToBottom() {
    await nextTick();
    if (messagesContainer.value) {
        messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
    }
}

async function loadMessages() {
    try {
        const response = await axios.get(
            `/customer/orders/${encodeURIComponent(props.orderUuid)}/chat`,
        );
        messages.value = response.data.messages;
        if (props.isStaff && response.data.marked_seen_count) {
            window.dispatchEvent(new CustomEvent('admin-unread-messages-read', {
                detail: {
                    type: 'orders',
                    count: response.data.marked_seen_count,
                    orderUuid: props.orderUuid,
                },
            }));
        }
        await scrollToBottom();
    } catch (error) {
        errorMessage.value = 'Order messages could not be loaded.';
    } finally {
        isLoading.value = false;
    }
}

function receiveMessage(message) {
    addMessage(message);
    if (props.isStaff && message.sender_type === 'customer') {
        loadMessages();
    }
}

async function sendMessage() {
    const text = messageText.value.trim();
    if (!text || isSending.value) {
        return;
    }

    stopTypingHeartbeat();
    isSending.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.post(
            `/customer/orders/${encodeURIComponent(props.orderUuid)}/chat/messages`,
            { message: text },
        );
        addMessage(response.data);
        messageText.value = '';
        await scrollToBottom();
    } catch (error) {
        errorMessage.value = 'Your message could not be sent. Please try again.';
    } finally {
        isSending.value = false;
    }
}

async function sendTypingHeartbeat() {
    if (!messageText.value.trim() || isLoading.value || isSending.value) {
        return;
    }

    try {
        await axios.post(
            `/customer/orders/${encodeURIComponent(props.orderUuid)}/chat/typing`,
        );
    } catch (error) {
        stopTypingHeartbeat();
    }
}

function handleMessageInput() {
    if (!messageText.value.trim()) {
        stopTypingHeartbeat();
        return;
    }

    if (!typingHeartbeat) {
        sendTypingHeartbeat();
        typingHeartbeat = setInterval(sendTypingHeartbeat, 1200);
    }
}

function stopTypingHeartbeat() {
    if (typingHeartbeat) {
        clearInterval(typingHeartbeat);
        typingHeartbeat = null;
    }
}

function handleTypingEvent(event) {
    const ownSenderType = props.isStaff ? 'support' : 'customer';
    if (event.sender_type === ownSenderType) {
        return;
    }

    isOtherTyping.value = true;
    clearTimeout(typingExpiry);
    typingExpiry = setTimeout(() => {
        isOtherTyping.value = false;
    }, 3000);
}

onMounted(() => {
    window.Echo.private(channelName)
        .listen('.OrderChatMessageSent', receiveMessage)
        .listen('.OrderChatTyping', handleTypingEvent);
    loadMessages();
});

onBeforeUnmount(() => {
    stopTypingHeartbeat();
    clearTimeout(typingExpiry);
    window.Echo.leave(channelName);
});
</script>

<template>
    <div class="flex h-[28rem] min-h-0 flex-col overflow-hidden rounded-lg border border-gray-200 bg-white">
        <div ref="messagesContainer" class="flex-1 space-y-3 overflow-y-auto p-4">
            <p v-if="isLoading" class="text-sm text-gray-500" role="status">
                Loading messages...
            </p>
            <p v-else-if="!messages.length" class="text-sm text-gray-500">
                No messages yet. Start the conversation about this order.
            </p>

            <p
                v-if="isOtherTyping"
                class="flex items-center gap-2 text-sm text-gray-500"
                role="status"
                aria-live="polite"
            >
                <span class="flex items-center gap-1" aria-hidden="true">
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-orange-500 [animation-delay:-0.3s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-orange-500 [animation-delay:-0.15s]"></span>
                    <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-orange-500"></span>
                </span>
                {{ props.isStaff ? 'Customer is typing' : 'Support is typing' }}
            </p>

            <div
                v-for="message in messages"
                :key="message.id"
                class="flex"
                :class="isOwnMessage(message) ? 'justify-end' : 'justify-start'"
            >
                <div
                    class="max-w-[85%] rounded-xl px-3 py-2 text-sm"
                    :class="isOwnMessage(message) ? 'bg-orange-500 text-white' : 'bg-gray-100 text-gray-900'"
                >
                    <p class="mb-1 text-xs font-semibold opacity-75">
                        {{ message.sender_name || (message.sender_type === 'support' ? 'Support' : 'Customer') }}
                    </p>
                    <p class="whitespace-pre-wrap break-words">{{ message.text }}</p>
                    <time
                        v-if="message.created_at"
                        class="mt-1 block text-right text-xs opacity-70"
                        :datetime="message.created_at"
                    >
                        {{ formatDato(message.created_at) }}
                    </time>
                </div>
            </div>
        </div>

        <p v-if="errorMessage" class="border-t border-red-100 px-4 py-2 text-sm text-red-700" role="alert">
            {{ errorMessage }}
        </p>

        <form class="flex gap-2 border-t border-gray-200 p-3" @submit.prevent="sendMessage">
            <input
                v-model="messageText"
                type="text"
                maxlength="5000"
                autocomplete="off"
                placeholder="Write a message..."
                aria-label="Order chat message"
                class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm focus:border-orange-500 focus:ring-orange-500"
                :disabled="isLoading || isSending"
                @input="handleMessageInput"
            />
            <button
                type="submit"
                class="rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50"
                :disabled="!messageText.trim() || isSending || isLoading"
            >
                Send
            </button>
        </form>
    </div>
</template>
