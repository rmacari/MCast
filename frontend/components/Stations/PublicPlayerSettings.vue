<template>
    <section
        class="card"
        role="region"
        aria-labelledby="hdr_public_player_settings"
    >
        <div class="card-header text-bg-primary">
            <h3
                id="hdr_public_player_settings"
                class="card-title"
            >
                {{ $gettext('Player Público') }}
            </h3>
        </div>
        <div class="card-body">
            <loading :loading="propsLoading" lazy>
                <admin-stations-form
                    v-if="props"
                    v-bind="props"
                    is-edit-mode
                    public-page-only
                    :edit-url="editUrl"
                    @submitted="onSubmitted"
                />
            </loading>
        </div>
    </section>
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { useRouter } from "vue-router";
import AdminStationsForm from "~/components/Admin/Stations/StationForm.vue";
import Loading from "~/components/Common/Loading.vue";
import { ApiAdminVueStationsFormProps } from "~/entities/ApiInterfaces.ts";
import { QueryKeys, queryKeyWithStation } from "~/entities/Queries.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";

const { getStationApiUrl } = useApiRouter();
const editUrl = getStationApiUrl("/profile/edit");
const propsUrl = getStationApiUrl("/vue/profile/edit");
const { axios } = useAxios();
const { data: props, isLoading: propsLoading } =
    useQuery<ApiAdminVueStationsFormProps>({
        queryKey: queryKeyWithStation([QueryKeys.StationProfile, "edit"]),
        queryFn: async ({ signal }) => {
            const { data } = await axios.get<ApiAdminVueStationsFormProps>(
                propsUrl.value,
                { signal },
            );
            return data;
        },
    });

const router = useRouter();
const onSubmitted = async () => {
    await router.go(0);
};
</script>
