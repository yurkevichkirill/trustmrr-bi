"use client";

import { Box, Button, Typography } from "@mui/material";
import Link from "next/link";

export default function NotFound() {
  return (
    <Box sx={{ py: 8, textAlign: "center" }}>
      <Typography variant="h4" component="h1" gutterBottom>
        Страница не найдена
      </Typography>
      <Typography color="text.secondary" sx={{ mb: 3 }}>
        Проверьте адрес или вернитесь в каталог стартапов.
      </Typography>
      <Button component={Link} href="/" variant="contained">
        В каталог
      </Button>
    </Box>
  );
}
