<template>
    <modal-form
        ref="$modal"
        :loading="loading"
        :title="langTitle"
        :error="error"
        :disable-save-button="r$.$invalid"
        @submit="doSubmit"
        @hidden="clearContents"
    >
        <tabs ref="$tabs">
            <form-basic-info/>
            <form-schedule v-model:schedule-items="form.schedule_items" />
            <playlist-link-list-tab
                v-if="isEditMode && form.source === PlaylistSources.Playlists"
                tab-id="playlist_members"
                :label="$gettext('Membros do Grupo')"
                :description="$gettext('Este grupo de playlists agrupa as playlists abaixo para tocar, organizar e agendar em bloco:')"
                empty-id="no_playlist_members"
                :empty-label="$gettext('Nenhuma playlist neste grupo')"
                :empty-text="$gettext('Este grupo ainda não possui playlists vinculadas. Você pode adicionar playlists a este grupo na aba Grupos de Playlists.')"
                :items="playlistMembers"
                @navigate="onNavigateToPlaylist"
            />
            <playlist-link-list-tab
                v-if="isEditMode && stationData.enablePlaylistGroups"
                tab-id="group_memberships"
                :label="$gettext('Grupos')"
                :description="$gettext('Esta playlist faz parte dos seguintes Grupos de Playlists:')"
                empty-id="no_playlist_groups"
                :empty-label="$gettext('Nenhum grupo vinculado')"
                :empty-text="$gettext('Esta playlist ainda não faz parte de nenhum Grupo de Playlists. Grupos servem para juntar várias playlists sob um mesmo agendamento ou organização (crie grupos na aba Grupos de Playlists).')"
                :items="playlistGroups"
                @navigate="onNavigateToPlaylist"
            />
            <form-intro-outro v-if="form.source === PlaylistSources.Songs" />
            <form-advanced v-if="form.source !== PlaylistSources.Requests" />
        </tabs>
    </modal-form>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref, toRef, useTemplateRef } from "vue";
import { useDialog } from "~/components/Common/Dialogs/useDialog.ts";
import ModalForm from "~/components/Common/ModalForm.vue";
import Tabs from "~/components/Common/Tabs.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import FormAdvanced from "~/components/Stations/Playlists/Form/Advanced.vue";
import FormBasicInfo from "~/components/Stations/Playlists/Form/BasicInfo.vue";
import FormIntroOutro from "~/components/Stations/Playlists/Form/IntroOutro.vue";
import {
    StationPlaylistsRecord,
    useStationsPlaylistsForm,
} from "~/components/Stations/Playlists/Form/form.ts";
import PlaylistLinkListTab from "~/components/Stations/Playlists/Form/PlaylistLinkListTab.vue";
import FormSchedule from "~/components/Stations/Playlists/Form/Schedule.vue";
import { PlaylistSources } from "~/entities/ApiInterfaces";
import {
    PlaylistBreadcrumb,
    StationPlaylistEnriched,
} from "~/entities/StationPlaylist.ts";
import mergeExisting from "~/functions/mergeExisting.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import {
    BaseEditModalEmits,
    BaseEditModalProps,
    ModalFormTemplateRef,
    useBaseEditModal,
} from "~/functions/useBaseEditModal";
import { useTranslate } from "~/vendor/gettext";
import { useAppCollectScope } from "~/vendor/regle.ts";

const props = defineProps<BaseEditModalProps>();

const emit = defineEmits<BaseEditModalEmits & ((e: "needs-restart") => void)>();

const $modal = useTemplateRef<ModalFormTemplateRef | null>("$modal");

const { notifySuccess } = useNotify();
const stationData = useStationData();

const formStore = useStationsPlaylistsForm();
const { form, r$ } = storeToRefs(formStore);
const { $reset: resetForm } = formStore;

const { r$: validatedr$ } = useAppCollectScope("stations-playlists");

const playlistGroups = ref<PlaylistBreadcrumb[]>([]);
const playlistMembers = ref<PlaylistBreadcrumb[]>([]);

const {
    loading,
    error,
    isEditMode,
    clearContents,
    create,
    edit,
    doSubmit,
    close,
} = useBaseEditModal<StationPlaylistsRecord, StationPlaylistEnriched>(
    toRef(props, "createUrl"),
    emit,
    $modal,
    resetForm,
    (data) => {
        r$.value.$reset({
            toState: mergeExisting(r$.value.$value, data),
        });

        playlistGroups.value = data.playlist_groups ?? [];

        playlistMembers.value = (data.playlists ?? []).map((member) => ({
            id: member.id,
            name: member.name,
        }));
    },
    async () => {
        const { valid } = await validatedr$.$validate();
        return { valid, data: form.value };
    },
    {
        onSubmitSuccess: () => {
            notifySuccess();
            emit("relist");
            emit("needs-restart");
            close();
        },
    },
);

const { getStationApiUrl } = useApiRouter();
const { showAlert } = useDialog();
const { $gettext } = useTranslate();
const $tabs = useTemplateRef("$tabs");

const onNavigateToPlaylist = async (
    item: PlaylistBreadcrumb,
): Promise<void> => {
    if (r$.value.$anyEdited) {
        const { value } = await showAlert({
            title: $gettext("Discard unsaved changes?"),
            confirmButtonClass: "btn-danger",
            confirmButtonText: $gettext("Discard"),
        });

        if (!value) {
            return;
        }
    }

    await edit(getStationApiUrl(`/playlist/${item.id}`).value);

    $tabs.value?.selectTab("basic_info");
};

const editMembers = async (recordUrl: string): Promise<void> => {
    await edit(recordUrl);

    $tabs.value?.selectTab("playlist_members");
};

const editMemberships = async (recordUrl: string): Promise<void> => {
    await edit(recordUrl);

    $tabs.value?.selectTab("group_memberships");
};

const langTitle = computed(() => {
    return isEditMode.value
        ? $gettext("Edit Playlist")
        : $gettext("Add Playlist");
});

defineExpose({
    create,
    edit,
    editMembers,
    editMemberships,
    close,
});
</script>
