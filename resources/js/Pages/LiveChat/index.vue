<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue'
import { Head } from '@inertiajs/vue3';
import ListUser from './Partials/ListUser.vue';
import ChatBox from './Partials/ChatBox.vue';

// Define the prop to receive the orderList
const props = defineProps({
  users: Array, // Make sure it's passed as an object
    currentuser_id: String
});

const UserID = ref('');


</script>


<template>
    <Head title="LiveChat" />

    <AuthenticatedLayout>

        <template #header>
            <h2
                class="text-xl font-semibold leading-tight text-gray-800"
            >
                LiveChat
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="mb-4 flex justify-end">
                    <Link
                        :href="route('livechat.support.index')"
                        class="rounded-md bg-orange-500 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-600"
                    >
                        Customer Support Inbox
                    </Link>
                </div>
                <div
                    class="overflow-hidden bg-white shadow-sm sm:rounded-lg flex"
                >
                    <div class="w-1/4"><ListUser :users="users" @send-id="(uuid)=>{UserID = uuid}" /></div>

                    <div class="w-3/4"><ChatBox :user_id="UserID" :currentuser_id="currentuser_id"/></div>

                </div>
            </div>
        </div>
    </AuthenticatedLayout>



</template>
