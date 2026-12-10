"use client";

import { Button } from "@mui/material";
import ArrowBackOutlined from "@mui/icons-material/ArrowBackOutlined";
import { useRouter } from "next/navigation";

/** «Назад» по истории браузера; при прямом переходе по ссылке — в раздел-родитель. */
export function BackButton({ fallback }: { fallback: string }) {
  const router = useRouter();
  return (
    <Button
      startIcon={<ArrowBackOutlined />}
      onClick={() => (window.history.length > 1 ? router.back() : router.push(fallback))}
      sx={{ mb: 1 }}
    >
      Назад
    </Button>
  );
}
