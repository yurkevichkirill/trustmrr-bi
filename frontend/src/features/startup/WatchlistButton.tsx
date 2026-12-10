"use client";

import { Button, Dialog, DialogActions, DialogContent, DialogTitle, TextField, Typography } from "@mui/material";
import StarOutlined from "@mui/icons-material/StarOutlined";
import StarBorderOutlined from "@mui/icons-material/StarBorderOutlined";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { useForm, useWatch } from "react-hook-form";
import { watchlistApi } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import { watchlistNoteSchema, type WatchlistNoteValues } from "@/lib/schemas/forms";
import { toast } from "@/store/toast";

export const WATCHLIST_KEY = ["watchlist"] as const;

/** Диалог заметки к избранному (добавление или изменение). */
export function WatchlistNoteDialog({
  open,
  slug,
  name,
  initialNote,
  exists,
  onClose,
}: {
  open: boolean;
  slug: string;
  name: string;
  initialNote: string | null;
  exists: boolean;
  onClose: () => void;
}) {
  const qc = useQueryClient();
  const { register, handleSubmit, formState, control } = useForm<WatchlistNoteValues>({
    resolver: zodResolver(watchlistNoteSchema),
    values: { note: initialNote ?? "" },
  });
  const save = useMutation({
    mutationFn: (note: string) => watchlistApi.save(slug, note.trim() || null),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: WATCHLIST_KEY });
      toast.success(exists ? "Заметка сохранена" : "Добавлено в избранное");
      onClose();
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const length = useWatch({ control, name: "note" })?.length ?? 0;
  return (
    <Dialog open={open} onClose={onClose} fullWidth maxWidth="sm">
      <form noValidate onSubmit={handleSubmit((v) => save.mutate(v.note))}>
        <DialogTitle>Избранное: {name}</DialogTitle>
        <DialogContent>
          <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
            Заметка видна только вам. Можно оставить пустой.
          </Typography>
          <TextField
            label="Заметка"
            multiline
            minRows={3}
            fullWidth
            autoFocus
            {...register("note")}
            error={!!formState.errors.note}
            helperText={formState.errors.note?.message ?? `${length} / 1000`}
          />
        </DialogContent>
        <DialogActions>
          <Button onClick={onClose}>Отмена</Button>
          <Button type="submit" variant="contained" disabled={save.isPending}>
            Сохранить
          </Button>
        </DialogActions>
      </form>
    </Dialog>
  );
}

/** Кнопка «В избранное» на карточке стартапа (UC-13). */
export function WatchlistButton({ slug, name }: { slug: string; name: string }) {
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const { data: items } = useQuery({ queryKey: WATCHLIST_KEY, queryFn: watchlistApi.list });
  const item = items?.find((i) => i.slug === slug);
  const remove = useMutation({
    mutationFn: () => watchlistApi.remove(slug),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: WATCHLIST_KEY });
      toast.success("Удалено из избранного");
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  return (
    <>
      {item ? (
        <>
          <Button variant="contained" color="secondary" startIcon={<StarOutlined />} onClick={() => setOpen(true)}>
            В избранном
          </Button>
          <Button color="inherit" onClick={() => remove.mutate()} disabled={remove.isPending}>
            Убрать
          </Button>
        </>
      ) : (
        <Button variant="outlined" startIcon={<StarBorderOutlined />} onClick={() => setOpen(true)} disabled={!items}>
          В избранное
        </Button>
      )}
      <WatchlistNoteDialog open={open} slug={slug} name={name} initialNote={item ? item.note : null} exists={!!item} onClose={() => setOpen(false)} />
    </>
  );
}
