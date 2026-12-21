<template>
    <loading :loading="isLoading" lazy>
        <div
            v-if="user"
            class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3"
        >
            <div class="d-flex align-items-center gap-3">
                <avatar
                    v-if="user.avatar.url_128"
                    class="flex-shrink-0 rounded-circle overflow-hidden border"
                    :url="user.avatar.url_128"
                    :service="user.avatar.service_name"
                    :service-url="user.avatar.service_url"
                />

                <div>
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <h3 class="h5 fw-bold m-0">
                            {{ user.name || $gettext('MCast User') }}
                        </h3>
                        <span
                            v-for="role in user.roles"
                            :key="role.id"
                            class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary fw-semibold px-2 py-1"
                            style="font-size: 0.72rem;"
                        >
                            {{ role.name }}
                        </span>
                    </div>
                    <div class="text-muted small mt-1">
                        {{ user.email }}
                    </div>
                </div>
            </div>

            <div
                v-if="slots.default"
                class="flex-shrink-0 d-flex align-items-center gap-2"
            >
                <slot />
            </div>
        </div>
    </loading>
</template>
<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import Avatar from "~/components/Common/Avatar.vue";
import { QueryKeys } from "~/entities/Queries.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import Loading from "../Common/Loading.vue";

const slots = defineSlots();

const { axios } = useAxios();

const { getApiUrl } = useApiRouter();
const userUrl = getApiUrl("/frontend/account/me");

type Row = {
    name: string | null;
    email: string;
    avatar: {
        url_32: string;
        url_64: string;
        url_128: string;
        service_name: string;
        service_url: string;
    };
    roles: {
        id: number;
        name: string;
    }[];
};

const {
    data: user,
    isLoading,
    refetch,
} = useQuery<Row>({
    queryKey: [QueryKeys.AccountIndex, "profile"],
    queryFn: async ({ signal }) => {
        const { data } = await axios.get<Row>(userUrl.value, { signal });
        return data;
    },
    placeholderData: () => ({
        name: null,
        email: "",
        avatar: {
            url_32: "",
            url_64: "",
            url_128: "",
            service_name: "",
            service_url: "",
        },
        roles: [],
    }),
});

const reload = () => {
    void refetch();
};

defineExpose({
    reload,
});
</script>
