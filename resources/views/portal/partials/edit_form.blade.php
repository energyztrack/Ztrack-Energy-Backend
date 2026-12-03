<div x-show="isEditing({{ $kindExpr }})" x-cloak class="mt-3 p-4 rounded-xl border border-indigo-200 bg-indigo-50/70 space-y-3 text-xs">
    <div class="flex items-center justify-between border-b border-indigo-200 pb-2">
        <span class="font-bold text-indigo-900 text-sm" x-text="editState.title || 'Edit Details'"></span>
        <button type="button" @click="cancelEdit()" class="text-indigo-500 hover:text-indigo-800 font-bold text-base">&times;</button>
    </div>
    <form @submit.prevent="saveEdit()" class="space-y-3">
        <div class="grid sm:grid-cols-2 gap-3">
            <template x-for="f in editState.fields" :key="f.key">
                <div :class="f.full || f.type === 'textarea' ? 'sm:col-span-2' : ''">
                    <label class="block font-semibold text-slate-700 mb-1" x-text="f.label"></label>
                    <template x-if="f.type === 'select'">
                        <select x-model="editState.values[f.key]" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white text-slate-900">
                            <template x-for="opt in (f.options || [])" :key="opt.value ?? opt">
                                <option :value="opt.value ?? opt" :selected="String(opt.value ?? opt) === String(editState.values[f.key] ?? '')" x-text="opt.label ?? opt"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="f.type === 'textarea'">
                        <textarea rows="2" x-model="editState.values[f.key]" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white text-slate-900"></textarea>
                    </template>
                    <template x-if="f.type === 'file'">
                        <input type="file" :accept="f.accept || '*/*'" @change="editState.files[f.key] = $event.target.files[0] || null" class="w-full border border-slate-300 rounded-lg p-1.5 bg-white text-slate-900">
                    </template>
                    <template x-if="!['select', 'textarea', 'file'].includes(f.type)">
                        <input :type="f.type || 'text'" :step="f.type === 'number' ? 'any' : null" x-model="editState.values[f.key]" class="w-full border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white text-slate-900">
                    </template>
                </div>
            </template>
        </div>
        <div class="flex items-center justify-end gap-2 pt-2 border-t border-indigo-200">
            <button type="button" @click="cancelEdit()" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-semibold hover:bg-slate-50">Cancel</button>
            <button type="submit" :disabled="editState.saving" class="px-4 py-1.5 rounded-lg bg-indigo-600 text-white font-bold hover:bg-indigo-700 disabled:opacity-50" x-text="editState.saving ? 'Saving...' : 'Save Changes'"></button>
        </div>
    </form>
</div>
