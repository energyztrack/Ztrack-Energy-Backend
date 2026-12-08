<div class="in-place-morph" :class="isEditing({{ $kindExpr }}) ? 'is-open mt-3' : ''">
    <div class="in-place-morph-inner">
        <div x-show="isEditing({{ $kindExpr }})" x-cloak class="p-4 rounded-xl border border-emerald-600/35 bg-indigo-50/70 ring-2 ring-emerald-600/30 shadow-md space-y-3 text-xs">
            <div class="flex items-center justify-between border-b border-indigo-200 pb-2">
                <span class="font-bold text-indigo-900 text-sm" x-text="editState.title || 'Edit Details'"></span>
                <button type="button" @click="cancelEdit()" class="inline-flex items-center justify-center min-h-[40px] min-w-[40px] rounded-lg text-indigo-500 hover:text-indigo-800 hover:bg-indigo-100 font-bold text-base">&times;</button>
            </div>
            <form @submit.prevent="saveEdit()" class="space-y-3">
                <div class="grid sm:grid-cols-2 gap-3">
                    <template x-for="f in editState.fields" :key="f.key">
                        <div :class="f.full || f.type === 'textarea' ? 'sm:col-span-2' : ''">
                            <label class="block font-semibold text-slate-700 mb-1" x-text="f.label"></label>
                            <template x-if="f.type === 'select'">
                                <select x-model="editState.values[f.key]" class="w-full min-h-[42px] border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white text-slate-900">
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
                                <input :type="f.type || 'text'" :step="f.type === 'number' ? 'any' : null" x-model="editState.values[f.key]" class="w-full min-h-[42px] border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white text-slate-900">
                            </template>
                        </div>
                    </template>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-3 pt-2 border-t border-indigo-200">
                    <button type="button" @click="cancelEdit()" class="min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 font-semibold hover:bg-slate-50">Cancel</button>
                    <button type="submit" :disabled="editState.saving" class="btn-fitts-primary min-h-[44px] px-5 py-2 rounded-lg bg-indigo-600 text-white font-bold hover:bg-indigo-700 disabled:opacity-50" x-text="editState.saving ? 'Saving...' : 'Save Changes'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
