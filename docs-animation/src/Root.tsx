import React from "react";
import { Composition } from "remotion";
import { Lifecycle } from "./Lifecycle";

export const RemotionRoot: React.FC = () => {
  return (
    <Composition
      id="Lifecycle"
      component={Lifecycle}
      durationInFrames={900}
      fps={30}
      width={800}
      height={450}
    />
  );
};
